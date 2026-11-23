<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\EvaluationStatus;
use App\Enums\EvaluationType;
use App\Enums\WeeklyReportStatus;
use App\Events\DeploymentClosed;
use App\Events\DeploymentReopened;
use App\Models\Deployment;
use App\Models\DeploymentStatusEvent;
use App\Models\Evaluation;
use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Closing and reopening (Revisions R2, R3). A deployment closes when ALL of these hold:
 *  - status is completed
 *  - signed hours ≥ the program's required_ojt_hours
 *  - no weekly report is `submitted`
 *  - the FINAL evaluation is `reviewed`
 * check() runs after each action that can make the last condition true (report signed / returned,
 * final evaluation reviewed, deployment completed); whichever comes last closes it. closeNow()
 * lets a coordinator / admin close one whose conditions already hold. reopen() sets a closed one
 * back to completed (never automatic). Every close and reopen writes a DeploymentStatusEvent.
 * wouldClose() simulates an action without writing, so the UI can warn first.
 *
 * Hours are computed here (not via DeploymentMonitoringService) so the report, evaluation and
 * monitoring services can all depend on this one without a constructor cycle.
 */
class DeploymentClosureService
{
    public const TRIGGER_REPORT_SIGNED = 'report_signed';

    public const TRIGGER_REPORT_RETURNED = 'report_returned';

    public const TRIGGER_EVALUATION_REVIEWED = 'evaluation_reviewed';

    public const TRIGGER_DEPLOYMENT_COMPLETED = 'deployment_completed';

    public const TRIGGER_MANUAL_CLOSE = 'manual_close';

    public const TRIGGER_REOPEN = 'reopen';

    /** Close the deployment if every condition holds. Idempotent; returns whether it closed now. */
    public function check(Deployment $deployment, string $trigger, ?User $actor): bool
    {
        if (! in_array($trigger, [self::TRIGGER_REPORT_SIGNED, self::TRIGGER_REPORT_RETURNED, self::TRIGGER_EVALUATION_REVIEWED, self::TRIGGER_DEPLOYMENT_COMPLETED], true)) {
            throw new InvalidArgumentException("Unknown closing trigger [{$trigger}].");
        }

        return DB::transaction(function () use ($deployment, $trigger, $actor) {
            $locked = Deployment::query()->lockForUpdate()->findOrFail($deployment->id);

            if ($locked->status !== DeploymentStatus::Completed) {
                return false; // active, withdrawn, or already closed
            }

            $state = $this->state($locked);
            if (! $this->conditionsMet($state)) {
                return false;
            }

            $this->close($locked, $trigger, $actor, $state);

            return true;
        });
    }

    /**
     * Coordinator (own program) / admin: close a completed deployment whose four conditions
     * already hold. 422 listing the unmet conditions otherwise.
     */
    public function closeNow(User $actor, Deployment $deployment): Deployment
    {
        Gate::forUser($actor)->authorize('reopen', $deployment);

        return DB::transaction(function () use ($actor, $deployment) {
            $locked = Deployment::query()->lockForUpdate()->findOrFail($deployment->id);
            $state = $this->state($locked);
            $unmet = collect($this->conditions($locked, $state))->reject(fn (array $c) => $c['met']);

            if ($unmet->isNotEmpty()) {
                throw ValidationException::withMessages(['conditions' => $unmet->pluck('detail')->values()->all()]);
            }

            $this->close($locked, self::TRIGGER_MANUAL_CLOSE, $actor, $state);

            return $locked;
        });
    }

    /**
     * Coordinator (own program) / admin: set a CLOSED deployment back to completed so records can
     * be corrected. The partner regains access until it closes again. Never runs check().
     */
    public function reopen(User $actor, Deployment $deployment, string $reason): Deployment
    {
        Gate::forUser($actor)->authorize('reopen', $deployment);

        return DB::transaction(function () use ($actor, $deployment, $reason) {
            $locked = Deployment::query()->lockForUpdate()->findOrFail($deployment->id);

            if ($locked->status !== DeploymentStatus::Closed) {
                throw ValidationException::withMessages(['deployment' => 'Only a closed deployment can be reopened.']);
            }

            $locked->update(['status' => DeploymentStatus::Completed, 'closed_at' => null]);
            $event = DeploymentStatusEvent::create([
                'deployment_id' => $locked->id,
                'type' => DeploymentStatusEvent::REOPENED,
                'occurred_at' => now(),
                'trigger' => self::TRIGGER_REOPEN,
                'reason' => $reason,
                'actor_id' => $actor->id,
                'snapshot' => $this->state($locked),
            ]);
            DeploymentReopened::dispatch($locked, $event); // after commit

            return $locked;
        });
    }

    /**
     * Each closing condition with whether it holds now, for the coordinator's checklist.
     *
     * @return array{conditions: list<array{key: string, met: bool, detail: string}>, can_close_now: bool}
     */
    public function closeCheck(Deployment $deployment): array
    {
        $conditions = $this->conditions($deployment, $this->state($deployment));

        return [
            'conditions' => $conditions,
            'can_close_now' => collect($conditions)->every(fn (array $c) => $c['met']),
        ];
    }

    /**
     * Would this pending action close the deployment? Simulated; never writes.
     *
     * @param  string  $pendingAction  sign_report:{id} | return_report:{id} | review_final:{id} | complete
     */
    public function wouldClose(Deployment $deployment, string $pendingAction): bool
    {
        [$action, $id] = array_pad(explode(':', $pendingAction, 2), 2, null);
        $status = $deployment->status;
        $state = $this->state($deployment);

        switch ($action) {
            case 'sign_report':
            case 'return_report':
                $report = $deployment->weeklyReports()->whereKey((int) $id)->first();
                if (! $report || $report->status !== WeeklyReportStatus::Submitted) {
                    return false;
                }
                $state['pending_reports']--;
                if ($action === 'sign_report') {
                    $state['signed_hours'] = round($state['signed_hours'] + (float) $report->total_hours, 2);
                }
                break;
            case 'review_final':
                $evaluation = $deployment->evaluations()->whereKey((int) $id)->first();
                if (! $evaluation || $evaluation->type !== EvaluationType::Final || $evaluation->status !== EvaluationStatus::Submitted) {
                    return false;
                }
                $state['final_evaluation_status'] = EvaluationStatus::Reviewed->value;
                break;
            case 'complete':
                if ($status !== DeploymentStatus::Active) {
                    return false;
                }
                $status = DeploymentStatus::Completed;
                break;
            default:
                throw new InvalidArgumentException("Unknown pending action [{$pendingAction}].");
        }

        return $status === DeploymentStatus::Completed && $this->conditionsMet($state);
    }

    // Previews for the UI warnings (same scope as the action they preview, checked on the route).

    /**
     * @return array{would_close: bool, would_close_on_return: bool, intern_name: string}
     */
    public function reportImpact(WeeklyReport $report): array
    {
        $deployment = $report->deployment()->with('student.user')->firstOrFail();

        return [
            'would_close' => $this->wouldClose($deployment, "sign_report:{$report->id}"),
            'would_close_on_return' => $this->wouldClose($deployment, "return_report:{$report->id}"),
            'intern_name' => $deployment->student->user->name,
        ];
    }

    /**
     * @return array{would_close: bool}
     */
    public function evaluationImpact(Evaluation $evaluation): array
    {
        return ['would_close' => $this->wouldClose($evaluation->deployment, "review_final:{$evaluation->id}")];
    }

    /**
     * @return array{would_close: bool}
     */
    public function completionImpact(Deployment $deployment): array
    {
        return ['would_close' => $this->wouldClose($deployment, 'complete')];
    }

    /** 422 for any change to a closed deployment's records. */
    public static function ensureNotClosed(Deployment $deployment): void
    {
        if ($deployment->status === DeploymentStatus::Closed) {
            throw ValidationException::withMessages(['deployment' => 'This deployment is closed.']);
        }
    }

    // Helpers

    /**
     * @param  array{signed_hours: float, required_hours: int, pending_reports: int, final_evaluation_status: string|null}  $state
     */
    private function close(Deployment $locked, string $trigger, ?User $actor, array $state): void
    {
        $now = now();
        $locked->update(['status' => DeploymentStatus::Closed, 'closed_at' => $now]);
        DeploymentStatusEvent::create([
            'deployment_id' => $locked->id,
            'type' => DeploymentStatusEvent::CLOSED,
            'occurred_at' => $now,
            'trigger' => $trigger,
            'actor_id' => $actor?->id,
            'snapshot' => $state,
        ]);
        DeploymentClosed::dispatch($locked); // after commit
    }

    /**
     * The numbers the conditions use (also stored as the event snapshot).
     *
     * @return array{signed_hours: float, required_hours: int, pending_reports: int, final_evaluation_status: string|null}
     */
    private function state(Deployment $deployment): array
    {
        $deployment->loadMissing('student.user.program');

        return [
            'signed_hours' => round((float) $deployment->weeklyReports()->where('status', WeeklyReportStatus::Signed)->sum('total_hours'), 2),
            'required_hours' => (int) ($deployment->student?->user?->program?->required_ojt_hours ?? 486),
            'pending_reports' => $deployment->weeklyReports()->where('status', WeeklyReportStatus::Submitted)->count(),
            'final_evaluation_status' => $deployment->final()->first()?->status->value,
        ];
    }

    /**
     * @param  array{signed_hours: float, required_hours: int, pending_reports: int, final_evaluation_status: string|null}  $state
     */
    private function conditionsMet(array $state): bool
    {
        return $state['signed_hours'] >= $state['required_hours']
            && $state['pending_reports'] === 0
            && $state['final_evaluation_status'] === EvaluationStatus::Reviewed->value;
    }

    /**
     * @param  array{signed_hours: float, required_hours: int, pending_reports: int, final_evaluation_status: string|null}  $state
     * @return list<array{key: string, met: bool, detail: string}>
     */
    private function conditions(Deployment $deployment, array $state): array
    {
        $status = $deployment->status;
        $hours = fn (float $h) => rtrim(rtrim(number_format($h, 2, '.', ''), '0'), '.');
        $pending = $state['pending_reports'];
        $final = $state['final_evaluation_status'];

        return [
            [
                'key' => 'completed',
                'met' => $status === DeploymentStatus::Completed,
                'detail' => match ($status) {
                    DeploymentStatus::Completed => 'The deployment is marked completed.',
                    DeploymentStatus::Closed => 'The deployment is already closed.',
                    default => "The deployment is {$status->value}, not completed.",
                },
            ],
            [
                'key' => 'hours',
                'met' => $state['signed_hours'] >= $state['required_hours'],
                'detail' => sprintf('%s of %d required hours are countersigned.', $hours($state['signed_hours']), $state['required_hours']),
            ],
            [
                'key' => 'no_pending_reports',
                'met' => $pending === 0,
                'detail' => $pending === 0
                    ? 'No weekly report is waiting for the partner’s signature.'
                    : sprintf('%d weekly report%s waiting for the partner’s signature.', $pending, $pending === 1 ? ' is' : 's are'),
            ],
            [
                'key' => 'final_reviewed',
                'met' => $final === EvaluationStatus::Reviewed->value,
                'detail' => $final === EvaluationStatus::Reviewed->value
                    ? 'The final evaluation is reviewed.'
                    : ($final === null ? 'The partner hasn’t started the final evaluation.' : "The final evaluation is {$final}, not reviewed."),
            ],
        ];
    }
}
