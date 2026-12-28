<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\EvaluationType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\WeeklyReportStatus;
use App\Models\Deployment;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Support\SelectedSchoolYear;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/dashboard: numbers only, per role. The frontend writes the sentences.
 */
class DashboardService
{
    /** Open slots of a partner row aliased "ip" (never negative). */
    private const OPEN_SLOTS_SQL = "greatest(ip.intern_slots - (select count(*) from deployments x where x.industry_partner_id = ip.id and x.status = 'active'), 0)";

    public function __construct(
        private readonly DeploymentMonitoringService $monitoring,
        private readonly AssessmentStatusService $assessmentStatus,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $past = SelectedSchoolYear::past();
        if ($past !== null) {
            return $this->pastYear($user, $past);
        }

        return match ($user->role) {
            UserRole::Admin, UserRole::Dean => $this->admin($user),
            UserRole::Coordinator => $this->coordinator($user),
            UserRole::Partner => $this->partner($user),
            UserRole::Student => $this->student($user),
        };
    }

    /**
     * A past school year (admin, dean, coordinator): how it ended, for the students in scope.
     * "Placed" students had a placement that wasn't withdrawn.
     *
     * @return array<string, mixed>
     */
    private function pastYear(User $user, int $ayStart): array
    {
        $scope = $user->programScope();
        $deployments = fn (): QueryBuilder => DB::table('deployments as d')
            ->join('students as s', 's.id', '=', 'd.student_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->join('industry_partners as ip', 'ip.id', '=', 'd.industry_partner_id')
            ->leftJoin('evaluations as e', fn (JoinClause $j) => $j->on('e.deployment_id', '=', 'd.id')
                ->where('e.type', '=', EvaluationType::Final->value)->where('e.status', '=', 'reviewed'))
            ->whereIn('d.id', $this->monitoring->inYear($user)->select('deployments.id'));
        $counts = "count(distinct d.student_id) filter (where d.status <> 'withdrawn') as placed, "
            ."count(*) filter (where d.status in ('completed', 'closed')) as finished, "
            ."count(*) filter (where d.status = 'active') as ongoing, "
            ."count(*) filter (where d.status = 'withdrawn') as withdrawn, avg(e.final_rating) as avg_final";
        $rating = fn (object $r) => $r->avg_final === null ? null : round((float) $r->avg_final, 2);

        $students = DB::table('students as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('u.role', UserRole::Student->value)
            ->whereIn('u.status', [UserStatus::Active->value, UserStatus::Inactive->value])
            ->when($scope !== null, fn (QueryBuilder $q) => $q->whereIn('u.program_id', $scope))
            ->tap(fn (QueryBuilder $q) => SelectedSchoolYear::limitStudents($q, $ayStart, 's'))
            ->groupBy('u.program_id')->selectRaw('u.program_id, count(*) as n')->pluck('n', 'program_id');

        $total = $deployments()
            ->selectRaw($counts.", count(distinct d.industry_partner_id) filter (where d.status <> 'withdrawn') as partners")
            ->first();

        $byPartner = $deployments()->where('d.status', '<>', 'withdrawn')
            ->groupBy('ip.user_id', 'ip.company_name', 'ip.city')
            ->selectRaw('ip.user_id, ip.company_name as company, ip.city, count(*) as interns, avg(e.final_rating) as avg_final')
            ->orderByDesc('interns')->orderBy('ip.company_name')
            ->limit(10)
            ->get()
            ->map(fn (object $r) => [
                'id' => $r->user_id,
                'company' => $r->company,
                'city' => $r->city,
                'interns' => (int) $r->interns,
                'avg_final_rating' => $rating($r),
            ])->all();

        $byProgramId = $deployments()->groupBy('u.program_id')->selectRaw("u.program_id, {$counts}")->get()->keyBy('program_id');
        $byProgram = DB::table('programs')->whereIn('id', $students->keys())->orderBy('code')->get(['id', 'code', 'name'])
            ->map(function (object $p) use ($students, $byProgramId, $rating) {
                $r = $byProgramId->get($p->id);

                return [
                    'code' => $p->code,
                    'name' => $p->name,
                    'students' => (int) $students[$p->id],
                    'placed' => (int) ($r->placed ?? 0),
                    'finished' => (int) ($r->finished ?? 0),
                    'avg_final_rating' => $r ? $rating($r) : null,
                ];
            })->all();

        return [
            'role' => $user->role->value,
            'past_year' => SelectedSchoolYear::label($ayStart),
            'stats' => [
                'students' => (int) $students->sum(),
                'placed' => (int) $total->placed,
                'finished' => (int) $total->finished,
                'ongoing' => (int) $total->ongoing,
                'withdrawn' => (int) $total->withdrawn,
                'partners' => (int) $total->partners,
                'avg_final_rating' => $rating($total),
                'avg_final_descriptor' => EvaluationService::descriptor($rating($total)),
            ],
            'by_partner' => $byPartner,
            'by_program' => $byProgram,
        ];
    }

    /**
     * Admin and dean: partner figures cover every partner (shared by all programs); interns,
     * programs and evaluations are limited to a dean's institute.
     *
     * @return array<string, mixed>
     */
    private function admin(User $user): array
    {
        $scope = $user->programScope();
        $scopeIds = $this->monitoring->inYear($user)->select('deployments.id');

        $partnersByStatus = DB::table('users')->where('role', UserRole::Partner->value)
            ->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');

        $active = DB::table('deployments as d')
            ->join('industry_partners as ip', 'ip.id', '=', 'd.industry_partner_id')
            ->where('d.status', DeploymentStatus::Active->value)
            ->whereIn('d.id', $scopeIds)
            ->selectRaw('count(*) as deployments, count(distinct ip.province) as provinces')
            ->first();

        $unlocated = DB::table('industry_partners as ip')->join('users as u', 'u.id', '=', 'ip.user_id')
            ->whereNull('ip.location')
            ->whereIn('u.status', [UserStatus::Active->value, UserStatus::Pending->value])
            ->count();

        $withoutCoordinator = DB::table('programs as p')
            ->when($scope !== null, fn (QueryBuilder $q) => $q->whereIn('p.id', $scope))
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('users as c')->whereColumn('c.program_id', 'p.id')
                ->where('c.role', UserRole::Coordinator->value)->where('c.status', UserStatus::Active->value))
            ->orderBy('p.code')->pluck('p.code')->all();

        $awaitingReview = DB::table('evaluations')->where('status', 'submitted')->whereIn('deployment_id', $scopeIds)->count();

        $saturation = $this->activePartners()
            ->where('ip.intern_slots', '>', 0)
            ->selectRaw("ip.company_name as company, ip.city, ip.intern_slots as slots, (select count(*) from deployments x where x.industry_partner_id = ip.id and x.status = 'active') as filled")
            ->orderByRaw("(select count(*) from deployments x where x.industry_partner_id = ip.id and x.status = 'active')::float / ip.intern_slots desc")
            ->orderBy('ip.company_name')
            ->limit(5)
            ->get()
            ->map(fn (object $r) => [
                'company' => $r->company,
                'city' => $r->city,
                'filled' => (int) $r->filled,
                'slots' => (int) $r->slots,
                'open' => max(0, (int) $r->slots - (int) $r->filled),
            ])->all();

        return [
            'role' => $user->role->value,
            'stats' => [
                'active_partners' => (int) ($partnersByStatus[UserStatus::Active->value] ?? 0),
                'pending_partners' => (int) ($partnersByStatus[UserStatus::Pending->value] ?? 0),
                'active_deployments' => (int) $active->deployments,
                'provinces_covered' => (int) $active->provinces,
                'unlocated_partners' => $unlocated,
                'programs_without_coordinator' => $withoutCoordinator,
                'evaluations_awaiting_review' => $awaitingReview,
            ],
            'saturation_top' => $saturation,
            'queue' => [
                'pending_partner_approvals' => (int) ($partnersByStatus[UserStatus::Pending->value] ?? 0),
                'unlocated_partners' => $unlocated,
                'programs_without_coordinator' => count($withoutCoordinator),
                'evaluations_awaiting_review' => $awaitingReview,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function coordinator(User $user): array
    {
        $programId = $user->program_id ?? 0;
        $scopeIds = $this->monitoring->inYear($user)->select('deployments.id');

        $pending = DB::table('users')->where('role', UserRole::Student->value)
            ->where('status', UserStatus::Pending->value)->where('program_id', $programId)->count();

        $openSlots = (int) $this->activePartners()->sum(DB::raw(self::OPEN_SLOTS_SQL));

        $overdueByPartner = $this->monitoring->whereOverdue($this->monitoring->inYear($user))
            ->pluck('industry_partner_id')->countBy();

        $unplaced = DB::table('students as s')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('u.role', UserRole::Student->value)->where('u.status', UserStatus::Active->value)
            ->where('u.program_id', $programId)
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('deployments as d')->whereColumn('d.student_id', 's.id')
                ->whereIn('d.status', [DeploymentStatus::Active->value, DeploymentStatus::Completed->value, DeploymentStatus::Closed->value]))
            ->count();

        $byPartner = DB::table('deployments as d')
            ->join('industry_partners as ip', 'ip.id', '=', 'd.industry_partner_id')
            ->whereIn('d.id', $scopeIds)
            ->where('d.status', DeploymentStatus::Active->value)
            ->groupBy('ip.id', 'ip.company_name', 'ip.city', 'ip.intern_slots')
            ->selectRaw('ip.id, ip.company_name as company, ip.city, count(*) as interns, '.self::OPEN_SLOTS_SQL.' as open')
            ->orderByDesc('interns')->orderBy('ip.company_name')
            ->get();

        $rows = $byPartner->map(fn (object $r) => [
            'company' => $r->company,
            'city' => $r->city,
            'interns' => (int) $r->interns,
            'open' => (int) $r->open,
            'overdue' => (int) ($overdueByPartner[$r->id] ?? 0),
            'unplaced' => false,
        ])->all();
        $rows[] = ['company' => null, 'city' => null, 'interns' => $unplaced, 'open' => null, 'overdue' => null, 'unplaced' => true];

        $toReview = DB::table('evaluations')->where('status', 'submitted')->whereIn('deployment_id', $scopeIds)->count();
        $activeInterns = (int) $byPartner->sum('interns');
        $overdue = $overdueByPartner->sum();
        $assessments = $this->assessmentStatus->programSummary((int) $programId);

        return [
            'role' => 'coordinator',
            'stats' => [
                'active_interns' => $activeInterns,
                'pending_students' => $pending,
                'open_slots' => $openSlots,
                'overdue_interns' => $overdue,
                'unplaced_students' => $unplaced,
                'not_yet_assessed' => $assessments['students_not_ready'],
            ],
            'interns_by_partner' => $rows,
            'queue' => [
                'pending_students' => $pending,
                'overdue_interns' => $overdue,
                'unplaced_students' => $unplaced,
                'evaluations_to_review' => $toReview,
                'publish_skills_test' => ! $assessments['published'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function partner(User $user): array
    {
        $profile = $user->industryPartner;

        $deployments = $profile
            ? $this->monitoring->withProgress($profile->deployments()->where('status', DeploymentStatus::Active)->getQuery())
                ->with(['student.user.program', 'evaluations'])
                ->get()
            : collect();

        $evaluationsOpen = 0;
        $interns = [];
        foreach ($deployments as $deployment) {
            /** @var Deployment $deployment */
            $progress = $this->monitoring->progress($deployment);
            foreach (EvaluationType::cases() as $type) {
                $threshold = config("gias.evaluation.opens_at_percent.{$type->value}") * $progress['required_hours'] / 100;
                $done = $deployment->evaluations->contains(fn ($e) => $e->type === $type && in_array($e->status->value, ['submitted', 'reviewed'], true));
                if ($progress['signed_hours'] >= round($threshold, 2) && ! $done) {
                    $evaluationsOpen++;
                }
            }
            $interns[] = [
                'name' => $deployment->student->user->name,
                'program' => $deployment->student->user->program?->code,
                'signed_hours' => $progress['signed_hours'],
                'required_hours' => $progress['required_hours'],
                'last_report' => $progress['last_report_period_end'],
            ];
        }
        usort($interns, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        $toSign = $profile ? WeeklyReport::query()
            ->where('status', WeeklyReportStatus::Submitted)
            ->whereIn('deployment_id', $profile->deployments()->select('id'))
            ->count() : 0;

        $programs = collect($interns)->pluck('program')->filter()->unique()->sort()->values()->all();

        return [
            'role' => 'partner',
            'stats' => [
                'interns_hosted' => $deployments->count(),
                'slots' => (int) ($profile->intern_slots ?? 0),
                'reports_to_sign' => $toSign,
                'evaluations_open' => $evaluationsOpen,
                'programs_served' => $programs,
            ],
            'interns' => array_slice($interns, 0, 5),
            'queue' => [
                'reports_to_sign' => $toSign,
                'evaluations_open' => $evaluationsOpen,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function student(User $user): array
    {
        $deployment = $user->student?->deployments()
            ->whereIn('status', [DeploymentStatus::Active, DeploymentStatus::Completed, DeploymentStatus::Closed])
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderByDesc('start_date')
            ->with(['industryPartner', 'weeklyReports' => fn ($q) => $q->orderBy('week_number'), 'final'])
            ->first();

        if (! $deployment) {
            return [
                'role' => 'student',
                'stats' => null,
                'weeks_remaining_estimate' => null,
                'placement' => null,
                'next_steps' => [['type' => 'not_placed']],
            ];
        }

        $progress = $this->monitoring->progress($deployment);
        $reports = $deployment->weeklyReports;
        $lastReport = $reports->where('status', '!=', WeeklyReportStatus::Draft)->sortByDesc('week_number')->first();

        $signedWeeks = $reports->where('status', WeeklyReportStatus::Signed)->count();
        $remaining = max(0, $progress['required_hours'] - $progress['signed_hours']);
        $weeksRemaining = $signedWeeks > 0
            ? (int) ceil($remaining / max(1, $progress['signed_hours'] / $signedWeeks))
            : null;

        $nextReport = $deployment->status === DeploymentStatus::Active ? $this->nextReport($deployment) : null;

        $steps = [];
        if ($nextReport) {
            $steps[] = ['type' => 'report_due'] + $nextReport;
        }
        foreach ($reports->where('status', WeeklyReportStatus::Returned) as $returned) {
            $steps[] = ['type' => 'report_returned', 'week' => $returned->week_number, 'date' => $returned->period_end->toDateString()];
        }
        if ($deployment->final?->status->value === 'reviewed') {
            $steps[] = ['type' => 'evaluation_released', 'date' => $deployment->final->reviewed_at?->toDateString()];
        }

        $coordinator = User::query()->where('role', UserRole::Coordinator)->where('status', UserStatus::Active)
            ->where('program_id', $user->program_id)->value('name');

        return [
            'role' => 'student',
            'stats' => [
                'signed_hours' => $progress['signed_hours'],
                'required_hours' => $progress['required_hours'],
                'pending_hours' => $progress['pending_hours'],
                'deployment_status' => $deployment->status->value,
                'partner' => ['company' => $deployment->industryPartner->company_name, 'city' => $deployment->industryPartner->city],
                'last_report_period_end' => $lastReport?->period_end->toDateString(),
                'last_report_status' => $lastReport?->status->value,
            ],
            'weeks_remaining_estimate' => $weeksRemaining,
            'placement' => [
                'company' => $deployment->industryPartner->company_name,
                'city' => $deployment->industryPartner->city,
                'supervisor' => $deployment->industryPartner->contact_person,
                'coordinator' => $coordinator,
                'start_date' => $deployment->start_date->toDateString(),
                'next_report' => $nextReport,
            ],
            'next_steps' => $steps,
        ];
    }

    /**
     * The earliest finished week without a submitted/signed report; otherwise the week in
     * progress (due at its period end).
     *
     * @return array{week: int, date: string}|null
     */
    private function nextReport(Deployment $deployment): ?array
    {
        $filed = $deployment->weeklyReports
            ->whereIn('status', [WeeklyReportStatus::Submitted, WeeklyReportStatus::Signed])
            ->pluck('week_number')->all();
        $today = WeeklyReportService::today();

        for ($week = 1; $week <= 104; $week++) {
            [$start, $end] = WeeklyReportService::periodFor($deployment->start_date, $week);
            if ($start->toDateString() > $today) {
                return null;
            }
            if (! in_array($week, $filed, true)) {
                return ['week' => $week, 'date' => $end->toDateString()];
            }
        }

        return null;
    }

    private function activePartners(): QueryBuilder
    {
        return DB::table('industry_partners as ip')
            ->join('users as pu', 'pu.id', '=', 'ip.user_id')
            ->where('pu.status', UserStatus::Active->value);
    }
}
