<?php

namespace App\Services;

use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Evaluation;
use App\Models\User;
use App\Models\WeeklyReport;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GIAS Assistant tools for a STUDENT: only their own profile, deployment, reports, assessments
 * and reviewed evaluations. No input can name another student.
 */
class StudentAssistantTools extends AssistantToolset
{
    public function __construct(
        private readonly DeploymentMonitoringService $monitoring,
        private readonly AssessmentStatusService $assessmentStatus,
        private readonly SkillService $skills,
        private readonly EvaluationService $evaluations,
        private readonly DtrService $dtr,
    ) {}

    public function definitions(): array
    {
        return [
            self::tool('get_my_profile', 'The student\'s own account: name, program, student number and account status. Use for questions about their own registration or account.'),
            self::tool('get_my_deployment', 'The student\'s own OJT deployment: host company, supervisor contact, OJT Coordinator, status (active, completed, closed, reopened), signed / pending / required hours and whether a weekly report is overdue. Use for questions about hours or their placement. With a month, also that month\'s Daily Time Record summary.', [
                'month' => self::monthInput(),
            ]),
            self::tool('get_my_weekly_reports', 'The student\'s own weekly reports (newest first): week, period, hours, status and any return note. Optionally only one status.', [
                'status' => self::enum(['draft', 'submitted', 'signed', 'returned'], 'Only reports with this status.'),
            ]),
            self::tool('get_my_assessments', 'The student\'s own skills assessment: whether it is available and submitted, the overall score, and their skill levels.'),
            self::tool('get_my_evaluations', 'The student\'s own REVIEWED evaluations (midterm / final ratings), as shown on their evaluation page.'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getMyProfile(User $user, array $input): array
    {
        $user->loadMissing(['student', 'program']);

        return [
            'name' => $user->name,
            'program' => $user->program ? ['code' => $user->program->code, 'name' => $user->program->name] : null,
            'student_number' => $user->student?->student_number,
            'account_status' => $user->status->value,
            'link' => '/student',
        ];
    }

    /** @return array<string, mixed> */
    protected function getMyDeployment(User $user, array $input): array
    {
        $month = self::month($input);
        try {
            $data = $this->monitoring->forStudent($user);
        } catch (NotFoundHttpException) {
            return ['placed' => false, 'note' => 'Not placed yet. The OJT Coordinator assigns the Industry Partner.', 'link' => '/student/deployment'];
        }

        $d = $data['deployment'];
        $partner = $d->industryPartner;
        $progress = $data['progress'];
        $reopen = $d->activeReopen();

        return [
            'placed' => true,
            'status' => $d->status->value,
            'reopened_for_corrections' => $reopen ? ['reason' => $reopen->reason] : null,
            'start_date' => $d->start_date->toDateString(),
            'end_date' => $d->end_date?->toDateString(),
            'partner' => [
                'company' => $partner->company_name,
                'address' => "{$partner->address}, {$partner->city}, {$partner->province->value}",
                'supervisor' => $partner->contact_person,
                'supervisor_contact' => $partner->contact_number,
            ],
            'coordinator' => $data['coordinator'] ? ['name' => $data['coordinator']->name, 'email' => $data['coordinator']->email] : null,
            'hours' => [
                'signed' => $progress['signed_hours'],
                'pending_signature' => $progress['pending_hours'],
                'required' => $progress['required_hours'],
                'still_needed' => $progress['missing_hours'],
                'percent' => $progress['percent'],
            ],
            'overdue' => $progress['is_overdue'],
            'last_report_period_end' => $progress['last_report_period_end'],
            // Revision R5: the month's Daily Time Record, when asked for.
            'dtr_month' => $month ? $this->dtr->monthSummary($d, $month) : null,
            'link' => '/student/deployment',
        ];
    }

    /** @return array<string, mixed> */
    protected function getMyWeeklyReports(User $user, array $input): array
    {
        try {
            $deployment = $this->monitoring->forStudent($user)['deployment'];
        } catch (NotFoundHttpException) {
            return ['placed' => false, 'rows' => [], 'total' => 0, 'truncated' => false];
        }

        $reports = $deployment->weeklyReports
            ->when($input['status'] ?? null, fn ($c, string $s) => $c->filter(fn (WeeklyReport $r) => $r->status->value === $s))
            ->sortByDesc('week_number')
            ->map(fn (WeeklyReport $r) => [
                'week' => $r->week_number,
                'period' => $r->period_start->toDateString().' to '.$r->period_end->toDateString(),
                'hours' => (float) $r->total_hours,
                'status' => $r->status->value,
                'return_note' => self::userText($r->return_note),
                'tasks_written_by_student' => self::userText($r->tasks),
                'link' => '/student/deployment',
            ]);

        return self::rows($reports);
    }

    /** @return array<string, mixed> */
    protected function getMyAssessments(User $user, array $input): array
    {
        $student = $user->student()->firstOrFail();
        $status = $this->assessmentStatus->forStudent($student);
        $score = AssessmentAttempt::query()
            ->where('student_id', $student->id)
            ->where('status', AttemptStatus::Submitted)
            ->value('score_percent');

        return [
            'skills_assessment' => [
                'available' => Assessment::query()->where('program_id', $user->program_id)->where('status', AssessmentStatus::Published)->exists(),
                'status' => $status['status'],
                'overall_percent' => $score === null ? null : (float) $score,
            ],
            'ready_for_placement' => $status['ready'],
            'my_skill_levels' => array_map(
                fn (array $s) => ['skill' => $s['name'], 'level' => AttemptService::LEVEL_LABELS[$s['level']] ?? $s['level']],
                $this->skills->studentSkills($user),
            ),
            'link' => '/student/assessments',
        ];
    }

    /** @return array<string, mixed> */
    protected function getMyEvaluations(User $user, array $input): array
    {
        return self::rows($this->evaluations->forStudent($user)->map(fn (Evaluation $e) => [
            'type' => $e->type->value,
            'final_rating' => $e->final_rating === null ? null : (float) $e->final_rating,
            'descriptor' => EvaluationService::descriptor($e->final_rating),
            'partner_mean' => $e->partner_mean === null ? null : (float) $e->partner_mean,
            'coordinator_rating' => $e->coordinator_rating,
            'reviewed_at' => $e->reviewed_at?->toDateString(),
            'link' => '/student/evaluation',
        ]));
    }
}
