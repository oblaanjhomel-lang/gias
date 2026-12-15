<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\Program;
use App\Models\User;

/**
 * GIAS Assistant tools for an OJT COORDINATOR: their OWN program only. No tool takes a
 * program id; students are looked up by student number inside that program.
 */
class CoordinatorAssistantTools extends AssistantToolset
{
    public function __construct(
        private readonly AssistantRecordsService $records,
        private readonly ApprovalService $approvals,
    ) {}

    public function definitions(): array
    {
        return [
            self::tool('search_my_students', 'Find students in the coordinator\'s own program by name or student number, or list those matching a filter (pending approval, not assessed, unplaced, overdue weekly report, evaluation awaiting review, closed deployment). Returns names, student numbers and status flags.', [
                'query' => self::text('Part of a name or student number.'),
                'filter' => self::enum(AssistantRecordsService::STUDENT_FILTERS, 'Only students in this situation.'),
            ]),
            self::tool('get_student_summary', 'Everything about ONE student in the coordinator\'s program, by student number: profile, skills assessment status and skill levels, deployment and hours, evaluation status. With a month, also that month\'s Daily Time Record summary.', [
                'student_number' => self::text('The student number, e.g. 2023-00123.', 30),
                'month' => self::monthInput(),
            ], ['student_number']),
            self::tool('get_program_summary', 'Counts for the coordinator\'s own program: pending approvals, not assessed, unplaced, active, overdue, completed and closed deployments, evaluations to review, and open partner slots.'),
            self::tool('list_pending_student_approvals', 'Student registrations in the coordinator\'s program waiting for approval (oldest first).'),
        ];
    }

    /** @return array<string, mixed> */
    protected function searchMyStudents(User $user, array $input): array
    {
        return self::rows($this->records->searchStudents($user, $input['query'] ?? null, $input['filter'] ?? null));
    }

    /** @return array<string, mixed> */
    protected function getStudentSummary(User $user, array $input): array
    {
        return $this->records->studentSummary($user, $input['student_number'], self::month($input));
    }

    /** @return array<string, mixed> */
    protected function getProgramSummary(User $user, array $input): array
    {
        $program = Program::query()->findOrFail($user->program_id);

        return $this->records->programStats($program) + [
            'open_partner_slots_all_programs' => $this->records->openPartnerSlots(),
            'link' => '/coordinator',
        ];
    }

    /** @return array<string, mixed> */
    protected function listPendingStudentApprovals(User $user, array $input): array
    {
        $page = $this->approvals->students($user, ['status' => UserStatus::Pending->value]);

        $rows = collect($page->items())->map(fn (User $s) => [
            'name' => $s->name,
            'student_number' => $s->student?->student_number,
            'registered_on' => $s->created_at?->toDateString(),
            'link' => '/coordinator/approvals',
        ]);

        return ['rows' => $rows->take(self::maxRows())->all(), 'total' => $page->total(), 'truncated' => $page->total() > $rows->count()];
    }
}
