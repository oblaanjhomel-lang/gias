<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Models\Deployment;
use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * GIAS Assistant tools for an INDUSTRY PARTNER: only interns whose deployment at their site is
 * active or completed (R2), hosting history as counts (R3). Never assessment data (scores,
 * levels or answers), or any student who isn't deployed with them.
 */
class PartnerAssistantTools extends AssistantToolset
{
    public function __construct(
        private readonly DeploymentMonitoringService $monitoring,
        private readonly WeeklyReportService $reports,
        private readonly PartnerProfileService $profile,
        private readonly PartnerHostingHistoryService $history,
        private readonly DtrService $dtr,
    ) {}

    public function definitions(): array
    {
        return [
            self::tool('list_my_interns', 'Interns at the partner\'s site whose deployment is active or completed: name, program, signed / required hours and last report.'),
            self::tool('get_intern_hours', 'Week-by-week hours and report statuses for ONE intern at the partner\'s site. The name must match one from list_my_interns. With a month, also that month\'s Daily Time Record summary.', [
                'intern_name' => self::text('The intern\'s full name as listed by list_my_interns.'),
                'month' => self::monthInput(),
            ], ['intern_name']),
            self::tool('list_reports_awaiting_signature', 'Weekly reports from the partner\'s interns that are waiting for the partner\'s countersignature (oldest first).'),
            self::tool('get_my_slots_and_programs', 'The partner\'s intern slots, open slots, and the programs they accept interns from.'),
            self::tool('get_my_hosting_history', 'How many interns the partner hosted per academic term and program (counts only): hosted, completed, withdrawn, active.'),
        ];
    }

    /** @return array<string, mixed> */
    protected function listMyInterns(User $user, array $input): array
    {
        return self::rows($this->monitoring->partnerInterns($user)->map(fn (Deployment $d) => [
            'name' => $d->student->user->name,
            'program' => $d->student->user->program?->code,
            'status' => $d->status->value,
            'signed_hours' => $d->progress['signed_hours'],
            'required_hours' => $d->progress['required_hours'],
            'last_report_period_end' => $d->progress['last_report_period_end'],
            'link' => '/partner/interns',
        ]));
    }

    /** @return array<string, mixed> */
    protected function getInternHours(User $user, array $input): array
    {
        $month = self::month($input);
        $name = mb_strtolower(trim($input['intern_name']));
        $matches = $this->monitoring->partnerInterns($user)
            ->filter(fn (Deployment $d) => mb_strtolower($d->student->user->name) === $name)
            ->values();

        if ($matches->isEmpty()) {
            throw new ModelNotFoundException; // not an intern of theirs (or closed): no access
        }
        if ($matches->count() > 1) {
            self::fail('More than one of your interns has that name. Open Our interns to pick the right one.');
        }

        /** @var Deployment $deployment */
        $deployment = $matches->first();
        $weeks = $deployment->weeklyReports()->orderByDesc('week_number')->get()->map(fn (WeeklyReport $r) => [
            'week' => $r->week_number,
            'period' => $r->period_start->toDateString().' to '.$r->period_end->toDateString(),
            'hours' => (float) $r->total_hours,
            'status' => $r->status->value,
            'tasks_written_by_intern' => self::userText($r->tasks),
        ]);

        return [
            'intern' => $deployment->student->user->name,
            'signed_hours' => $deployment->progress['signed_hours'],
            'required_hours' => $deployment->progress['required_hours'],
            'weeks' => self::rows($weeks),
            // Revision R5: the month's Daily Time Record, when asked for.
            'dtr_month' => $month ? $this->dtr->monthSummary($deployment, $month) : null,
            'link' => '/partner/interns',
        ];
    }

    /** @return array<string, mixed> */
    protected function listReportsAwaitingSignature(User $user, array $input): array
    {
        $result = $this->reports->forPartner($user, ['status' => 'submitted']);
        $rows = collect($result['reports']->items())->map(fn (WeeklyReport $r) => [
            'intern' => $r->deployment->student->user->name,
            'week' => $r->week_number,
            'period' => $r->period_start->toDateString().' to '.$r->period_end->toDateString(),
            'hours' => (float) $r->total_hours,
            'submitted_on' => $r->submitted_at?->toDateString(),
            'link' => '/partner/interns',
        ]);

        return ['rows' => $rows->take(self::maxRows())->all(), 'total' => $result['counts']['submitted'], 'truncated' => $result['counts']['submitted'] > $rows->count()];
    }

    /** @return array<string, mixed> */
    protected function getMySlotsAndPrograms(User $user, array $input): array
    {
        $partner = $user->industryPartner()->firstOrFail();
        $active = $partner->deployments()->where('status', DeploymentStatus::Active)->count();

        return [
            'company' => $partner->company_name,
            'intern_slots' => $partner->intern_slots,
            'active_interns' => $active,
            'open_slots' => max(0, $partner->intern_slots - $active),
            'accepted_programs' => array_map(fn (array $p) => ['code' => $p['code'], 'name' => $p['name']], $this->profile->programs($user)),
            'link' => '/partner/skills',
        ];
    }

    /** @return array<string, mixed> */
    protected function getMyHostingHistory(User $user, array $input): array
    {
        $history = $this->history->history($user);

        return [
            'rows' => array_slice($history['rows'], 0, self::maxRows()),
            'totals' => $history['totals'],
            'note' => 'Counts only.',
            'link' => '/partner',
        ];
    }
}
