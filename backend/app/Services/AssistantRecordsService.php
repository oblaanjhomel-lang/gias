<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\DeploymentStatus;
use App\Enums\EvaluationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AssessmentAttempt;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\Program;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Read-only student and program lookups shared by the coordinator and admin / dean assistant tools.
 * Scope ALWAYS comes from the viewer (UserPolicy::manageStudent rules): a coordinator sees only
 * their own program, a dean their institute's, an admin everything. A student outside that scope is "not found".
 */
class AssistantRecordsService
{
    public const STUDENT_FILTERS = ['pending_approval', 'not_assessed', 'unplaced', 'overdue', 'awaiting_review', 'closed'];

    public function __construct(
        private readonly AssessmentStatusService $assessmentStatus,
        private readonly DeploymentMonitoringService $monitoring,
        private readonly RecipientService $recipients,
        private readonly DtrService $dtr,
    ) {}

    /**
     * Students the viewer may manage (admin: all; active dean: own institute; active coordinator: own program).
     *
     * @return Builder<Student>
     */
    public function studentsInScope(User $viewer): Builder
    {
        $scope = match ($viewer->role) {
            UserRole::Admin => null,
            UserRole::Dean, UserRole::Coordinator => $viewer->status === UserStatus::Active ? $viewer->programScope() : [],
            default => [],
        };

        return Student::query()->whereHas('user', fn (Builder $u) => $u
            ->where('role', UserRole::Student)
            ->when($scope !== null, fn (Builder $u) => $u->whereIn('program_id', $scope)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchStudents(User $viewer, ?string $query, ?string $filter, ?int $programId = null): array
    {
        $query = trim((string) $query);
        $like = '%'.addcslashes($query, '%_\\').'%';
        $finished = [DeploymentStatus::Active, DeploymentStatus::Completed, DeploymentStatus::Closed];

        $students = $this->studentsInScope($viewer)
            ->when($programId !== null, fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->where('program_id', $programId)))
            ->when($query !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('student_number', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->whereLike('name', $like))))
            ->when($filter === 'pending_approval', fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::Pending)))
            ->when(in_array($filter, ['not_assessed', 'unplaced'], true), fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::Active)))
            ->when($filter === 'unplaced', fn (Builder $q) => $q->whereDoesntHave('deployments', fn (Builder $d) => $d->whereIn('status', $finished)))
            ->when($filter === 'overdue', fn (Builder $q) => $q->whereIn('id', $this->monitoring->whereOverdue(Deployment::query())->select('student_id')))
            ->when($filter === 'awaiting_review', fn (Builder $q) => $q->whereHas('deployments.evaluations', fn (Builder $e) => $e->where('status', EvaluationStatus::Submitted)))
            ->when($filter === 'closed', fn (Builder $q) => $q->whereHas('deployments', fn (Builder $d) => $d->where('status', DeploymentStatus::Closed)))
            ->with(['user.program', 'deployments' => fn ($d) => $d->orderByDesc('start_date')->orderByDesc('id')])
            ->get()
            ->sortBy(fn (Student $s) => $s->user->name)
            ->values();

        $status = $this->assessmentStatus->forStudents($students->modelKeys());
        if ($filter === 'not_assessed') {
            $students = $students->filter(fn (Student $s) => ! $status[$s->id]['ready'])->values();
        }

        $prefix = $this->prefix($viewer);

        return $students->map(function (Student $s) use ($status, $prefix) {
            $latest = $s->deployments->first();
            $pending = $s->user->status === UserStatus::Pending;

            return [
                'name' => $s->user->name,
                'student_number' => $s->student_number,
                'program' => $s->user->program?->code,
                'account_status' => $s->user->status->value,
                'skills_assessment' => $status[$s->id]['status'],
                'deployment_status' => $latest?->status->value,
                'link' => $pending ? "{$prefix}/approvals" : "{$prefix}/monitoring",
            ];
        })->all();
    }

    /**
     * One student, looked up by student number INSIDE the viewer's scope.
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException outside the viewer's scope
     */
    public function studentSummary(User $viewer, string $studentNumber, ?string $month = null): array
    {
        $student = $this->studentsInScope($viewer)
            ->whereRaw('lower(student_number) = ?', [mb_strtolower(trim($studentNumber))])
            ->with(['user.program'])
            ->firstOrFail();
        Gate::forUser($viewer)->authorize('manageStudent', $student->user); // defence in depth

        $status = $this->assessmentStatus->forStudent($student);
        $score = AssessmentAttempt::query()
            ->where('student_id', $student->id)
            ->where('status', AttemptStatus::Submitted)
            ->value('score_percent');
        $deployment = $student->deployments()
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderByDesc('start_date')
            ->with(['industryPartner', 'evaluations', 'statusEvents.actor'])
            ->first();
        $prefix = $this->prefix($viewer);

        return [
            'name' => $student->user->name,
            'student_number' => $student->student_number,
            'program' => $student->user->program?->code,
            'year_level' => $student->year_level,
            'account_status' => $student->user->status->value,
            'skills_assessment' => [
                'status' => $status['status'],
                'ready_for_placement' => $status['ready'],
                'overall_percent' => $score === null ? null : (float) $score,
            ],
            'skill_levels' => $student->skills()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Skill $s) => ['skill' => $s->name, 'level' => AttemptService::LEVEL_LABELS[(int) $s->pivot->level] ?? $s->pivot->level])
                ->all(),
            'deployment' => $deployment ? $this->deploymentBrief($deployment) : null,
            // Revision R5: the month's Daily Time Record, when asked for.
            'dtr_month' => $deployment && $month ? $this->dtr->monthSummary($deployment, $month) : null,
            'link' => $student->user->status === UserStatus::Pending ? "{$prefix}/approvals" : "{$prefix}/monitoring",
        ];
    }

    /**
     * Counts for one program (coordinator: their own; admin: any).
     *
     * @return array<string, mixed>
     */
    public function programStats(Program $program): array
    {
        $students = fn () => Student::query()->whereHas('user', fn (Builder $u) => $u->where('role', UserRole::Student)->where('program_id', $program->id));
        $deployments = fn () => Deployment::query()->whereIn('student_id', $students()->select('id'));
        $byStatus = $deployments()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $coordinator = $this->recipients->programCoordinator($program->id);

        return [
            'program' => ['code' => $program->code, 'name' => $program->name],
            'coordinator' => $coordinator?->name,
            'has_active_coordinator' => $coordinator !== null,
            'pending_student_approvals' => $students()->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::Pending))->count(),
            'not_assessed' => $this->assessmentStatus->programSummary($program->id)['students_not_ready'],
            'unplaced' => $students()->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::Active))
                ->whereDoesntHave('deployments', fn (Builder $d) => $d->whereIn('status', [DeploymentStatus::Active, DeploymentStatus::Completed, DeploymentStatus::Closed]))
                ->count(),
            'deployments' => [
                'active' => (int) ($byStatus['active'] ?? 0),
                'overdue' => $this->monitoring->whereOverdue($deployments())->count(),
                'completed' => (int) ($byStatus['completed'] ?? 0),
                'closed' => (int) ($byStatus['closed'] ?? 0),
            ],
            'evaluations_to_review' => Evaluation::query()->where('status', EvaluationStatus::Submitted)
                ->whereIn('deployment_id', $deployments()->select('id'))->count(),
        ];
    }

    /** Open intern slots across all active partners (capacity is shared by every program). */
    public function openPartnerSlots(): int
    {
        return (int) DB::table('industry_partners as ip')
            ->join('users as pu', 'pu.id', '=', 'ip.user_id')
            ->where('pu.status', UserStatus::Active->value)
            ->sum(DB::raw("greatest(ip.intern_slots - (select count(*) from deployments x where x.industry_partner_id = ip.id and x.status = 'active'), 0)"));
    }

    /**
     * @return array<string, mixed>
     */
    private function deploymentBrief(Deployment $deployment): array
    {
        $progress = $this->monitoring->progress($deployment);
        $reopen = $deployment->activeReopen();

        return [
            'partner' => $deployment->industryPartner->company_name,
            'status' => $deployment->status->value,
            'reopened_for_corrections' => $reopen ? ['reason' => $reopen->reason, 'by' => $reopen->actor?->name] : null,
            'start_date' => $deployment->start_date->toDateString(),
            'hours' => ['signed' => $progress['signed_hours'], 'pending_signature' => $progress['pending_hours'], 'required' => $progress['required_hours']],
            'overdue' => $progress['is_overdue'],
            'evaluations' => $deployment->evaluations->map(fn (Evaluation $e) => [
                'type' => $e->type->value,
                'status' => $e->status->value,
                'final_rating' => $e->final_rating === null ? null : (float) $e->final_rating,
            ])->values()->all(),
        ];
    }

    private function prefix(User $viewer): string
    {
        return "/{$viewer->role->value}";
    }
}
