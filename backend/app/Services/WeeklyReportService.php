<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\WeeklyReportStatus;
use App\Events\WeeklyReportReturned;
use App\Events\WeeklyReportSigned;
use App\Events\WeeklyReportSubmitted;
use App\Events\WeeklyReportUnlocked;
use App\Models\Deployment;
use App\Models\DtrEntry;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Weekly OJT reports. Ownership is checked by WeeklyReportPolicy on the routes; this
 * service enforces the status flow (422):
 *   draft → submitted (student) → signed (partner, final) | returned (partner, with note)
 *   returned → submitted again after the student edits it.
 * Only draft / returned reports can be edited or deleted.
 * Deployment state (Revision R2): new reports only on an ACTIVE deployment; a RETURNED report may
 * still be corrected and resubmitted while it is COMPLETED; nothing changes on a CLOSED one.
 * Signing or returning runs the automatic-close check after its own commit.
 *
 * Week n covers start_date + 7·(n−1) through +6 days, ALWAYS computed here.
 */
class WeeklyReportService
{
    public function __construct(private readonly DeploymentClosureService $closure) {}

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} period start and end (inclusive)
     */
    public static function periodFor(CarbonInterface|string $startDate, int $week): array
    {
        $start = CarbonImmutable::parse($startDate)->startOfDay()->addDays(7 * ($week - 1));

        return [$start, $start->addDays(6)];
    }

    /** Today's date (Y-m-d) on the local (Philippine) calendar. */
    public static function today(): string
    {
        return CarbonImmutable::now(config('gias.local_timezone'))->toDateString();
    }

    /**
     * Weeks that have started for an active deployment, with any existing report.
     *
     * @return list<array{week_number: int, period_start: string, period_end: string, report_id: int|null, status: string|null}>
     */
    public function availableWeeks(Deployment $deployment): array
    {
        if ($deployment->status !== DeploymentStatus::Active) {
            return [];
        }

        $reports = $deployment->weeklyReports->keyBy('week_number');
        $weeks = [];
        for ($n = 1; $n <= 104; $n++) {
            [$start, $end] = self::periodFor($deployment->start_date, $n);
            if ($start->toDateString() > self::today()) {
                break;
            }
            $report = $reports->get($n);
            $weeks[] = [
                'week_number' => $n,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'report_id' => $report?->id,
                'status' => $report?->status->value,
            ];
        }

        return $weeks;
    }

    // Student

    /**
     * Create the week's report as a draft, or update it if it exists and is still editable.
     *
     * @param  array{week_number: int, tasks: string, learnings?: string|null}  $data
     */
    public function saveDraft(User $studentUser, array $data): WeeklyReport
    {
        $deployment = $this->activeDeploymentOf($studentUser);
        $week = (int) $data['week_number'];
        [$start, $end] = self::periodFor($deployment->start_date, $week);

        if ($start->toDateString() > self::today()) {
            $this->fail('week_number', "Week {$week} starts on {$start->format('j M Y')}. You can report on it from then.");
        }

        return DB::transaction(function () use ($deployment, $week, $start, $end, $data) {
            $report = WeeklyReport::query()
                ->where('deployment_id', $deployment->id)
                ->where('week_number', $week)
                ->lockForUpdate()
                ->first();

            if ($report && ! $report->status->isEditable()) {
                $this->fail('week_number', "Week {$week} is already {$report->status->value} and can’t be edited.");
            }

            $report ??= new WeeklyReport([
                'deployment_id' => $deployment->id,
                'week_number' => $week,
                'status' => WeeklyReportStatus::Draft,
            ]);
            $report->fill(['period_start' => $start, 'period_end' => $end] + $this->content($data))->save();

            return $this->recomputeTotal($report);
        });
    }

    /**
     * @param  array{tasks: string, learnings?: string|null}  $data
     */
    public function update(User $studentUser, WeeklyReport $report, array $data): WeeklyReport
    {
        return DB::transaction(function () use ($report, $data) {
            $report = $this->lock($report);
            $this->ensureEditable($report, 'edited');
            $this->ensureDeploymentOpen($report);

            $report->fill($this->content($data))->save();

            return $report;
        });
    }

    public function submit(User $studentUser, WeeklyReport $report): WeeklyReport
    {
        return DB::transaction(function () use ($report) {
            $report = $this->lock($report);
            $this->ensureEditable($report, 'submitted');
            $this->ensureDeploymentOpen($report);

            // Revision R5: the hours come from the week's DTR, so the week needs at least one day.
            if (! $report->dtrEntries()->exists()) {
                $this->fail('dtr', 'Add at least one DTR entry for this week before submitting it.');
            }
            if (mb_strlen(trim((string) $report->tasks)) < 20) {
                $this->fail('tasks', 'Describe your tasks in at least 20 characters before submitting.');
            }
            // Daily verification: days the partner flagged must be fixed (saving a day clears its flag).
            $flagged = $report->dtrEntries()->whereNotNull('flagged_at')->get()
                ->map(fn (DtrEntry $entry) => $entry->log_date->format('j M'));
            if ($flagged->isNotEmpty()) {
                $this->fail('dtr', 'Fix the days your supervisor flagged before submitting: '.$flagged->join(', ').'.');
            }

            $this->recomputeTotal($report);
            $report->update(['status' => WeeklyReportStatus::Submitted, 'submitted_at' => now()]);
            WeeklyReportSubmitted::dispatch($report); // after commit

            return $report;
        });
    }

    public function delete(User $studentUser, WeeklyReport $report): void
    {
        DB::transaction(function () use ($report) {
            $report = $this->lock($report);
            $this->ensureEditable($report, 'deleted');
            DeploymentClosureService::ensureNotClosed($report->deployment);
            $report->delete();
        });
    }

    // Industry partner

    public function sign(User $partnerUser, WeeklyReport $report): WeeklyReport
    {
        $signed = DB::transaction(function () use ($partnerUser, $report) {
            $report = $this->lock($report);
            DeploymentClosureService::ensureNotClosed($report->deployment);
            $this->ensureSubmitted($report, 'countersigned');

            $this->recomputeTotal($report); // the partner signs the week's DTR as it stands
            $report->update([
                'status' => WeeklyReportStatus::Signed,
                'signed_by' => $partnerUser->id,
                'signed_at' => now(),
            ]);
            WeeklyReportSigned::dispatch($report);

            return $report;
        });

        $this->closure->check($signed->deployment, DeploymentClosureService::TRIGGER_REPORT_SIGNED, $partnerUser);

        return $signed->refresh();
    }

    public function return(User $partnerUser, WeeklyReport $report, string $note): WeeklyReport
    {
        $returned = DB::transaction(function () use ($report, $note) {
            $report = $this->lock($report);
            DeploymentClosureService::ensureNotClosed($report->deployment);
            $this->ensureSubmitted($report, 'returned');

            $report->update(['status' => WeeklyReportStatus::Returned, 'return_note' => $note]);
            WeeklyReportReturned::dispatch($report);

            return $report;
        });

        $this->closure->check($returned->deployment, DeploymentClosureService::TRIGGER_REPORT_RETURNED, $partnerUser);

        return $returned->refresh();
    }

    // Coordinator / admin

    /**
     * Revision R3: unlock a SIGNED report for correction (signed → returned, with the note) on a
     * COMPLETED deployment that has been reopened at least once. Never on active or closed ones.
     * The student fixes and resubmits it (allowed on completed deployments), the partner signs again.
     */
    public function unlockSigned(User $actor, WeeklyReport $report, string $note): WeeklyReport
    {
        Gate::forUser($actor)->authorize('unlock', $report);

        $unlocked = DB::transaction(function () use ($actor, $report, $note) {
            $report = $this->lock($report);
            $deployment = $report->deployment;

            if ($deployment->status !== DeploymentStatus::Completed || ! $deployment->hasBeenReopened()) {
                $this->fail('deployment', 'Signed reports can only be unlocked on a reopened deployment.');
            }
            if ($report->status !== WeeklyReportStatus::Signed) {
                $this->fail('status', "Only signed reports can be unlocked; this one is {$report->status->value}.");
            }

            $previousSigner = $report->signed_by;
            $report->update([
                'status' => WeeklyReportStatus::Returned,
                'return_note' => $note,
                'signed_by' => null,
                'signed_at' => null,
            ]);
            Log::info('Weekly report unlocked for correction', [
                'report_id' => $report->id,
                'deployment_id' => $deployment->id,
                'week_number' => $report->week_number,
                'total_hours' => (float) $report->total_hours,
                'previously_signed_by' => $previousSigner,
                'actor_id' => $actor->id,
                'note' => $note,
            ]);
            WeeklyReportUnlocked::dispatch($report, $actor); // after commit

            return $report;
        });

        return $unlocked->refresh()->load('signedBy');
    }

    /**
     * Reports from deployments at the partner's site, newest work first; plus counts per status.
     *
     * @param  array{status?: string|null}  $filters
     * @return array{reports: LengthAwarePaginator<int, WeeklyReport>, counts: array<string, int>}
     */
    public function forPartner(User $partnerUser, array $filters): array
    {
        $profileId = $partnerUser->industryPartner()->value('id');
        $status = $filters['status'] ?? WeeklyReportStatus::Submitted->value;

        $atSite = fn () => WeeklyReport::query()
            ->whereHas('deployment', fn (Builder $q) => $q->where('industry_partner_id', $profileId)
                ->whereIn('status', DeploymentStatus::partnerVisibleValues()));

        $reports = $atSite()
            ->where('status', $status)
            ->with(['deployment.student.user.program', 'signedBy'])
            ->when(
                $status === WeeklyReportStatus::Submitted->value,
                fn (Builder $q) => $q->orderBy('submitted_at'), // oldest waiting first
                fn (Builder $q) => $q->orderByDesc('updated_at'),
            )
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $counts = $atSite()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n);

        return [
            'reports' => $reports,
            'counts' => [
                'submitted' => $counts['submitted'] ?? 0,
                'signed' => $counts['signed'] ?? 0,
                'returned' => $counts['returned'] ?? 0,
            ],
        ];
    }

    public function forPartnerShow(WeeklyReport $report): WeeklyReport
    {
        // Revision R5: the partner reviews the week's DTR instead of typed hours.
        return $report->load(['deployment.student.user.program', 'deployment.industryPartner', 'signedBy', 'dtrEntries']);
    }

    /**
     * Revision R5: total_hours = the week's DTR minutes / 60 (2 decimals). Called after every
     * entry change and on submit / sign; never taken from the client.
     */
    public function recomputeTotal(WeeklyReport $report): WeeklyReport
    {
        $minutes = (int) $report->dtrEntries()->sum('minutes');
        $report->forceFill(['total_hours' => round($minutes / 60, 2)])->save();

        return $report;
    }

    // Helpers

    /**
     * @param  array<string, mixed>  $data
     * @return array{tasks: string, learnings: string|null}
     */
    private function content(array $data): array
    {
        return [
            'tasks' => $data['tasks'],
            'learnings' => $data['learnings'] ?? null,
        ];
    }

    private function activeDeploymentOf(User $studentUser): Deployment
    {
        $deployment = $studentUser->student?->activeDeployment;

        if (! $deployment) {
            $this->fail('deployment', 'You need an active deployment to write weekly reports.');
        }

        return $deployment;
    }

    private function lock(WeeklyReport $report): WeeklyReport
    {
        return WeeklyReport::query()->with('deployment')->lockForUpdate()->findOrFail($report->id);
    }

    private function ensureEditable(WeeklyReport $report, string $action): void
    {
        if (! $report->status->isEditable()) {
            $this->fail('status', "This report is {$report->status->value}; only draft or returned reports can be {$action}.");
        }
    }

    private function ensureSubmitted(WeeklyReport $report, string $action): void
    {
        if ($report->status !== WeeklyReportStatus::Submitted) {
            $this->fail('status', "Only submitted reports can be {$action}; this one is {$report->status->value}.");
        }
    }

    /**
     * Active: any draft / returned report. Completed: only a RETURNED report (so hours can be
     * fixed before it closes). Closed: nothing. Withdrawn: nothing.
     */
    private function ensureDeploymentOpen(WeeklyReport $report): void
    {
        DeploymentClosureService::ensureNotClosed($report->deployment);

        $status = $report->deployment->status;
        if ($status === DeploymentStatus::Completed && $report->status === WeeklyReportStatus::Returned) {
            return;
        }
        if ($status !== DeploymentStatus::Active) {
            $this->fail('deployment', $status === DeploymentStatus::Completed
                ? 'This deployment is completed; only a returned report can still be corrected.'
                : 'This deployment is no longer active.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
