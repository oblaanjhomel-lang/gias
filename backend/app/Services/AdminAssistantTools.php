<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\UserStatus;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * GIAS Assistant tools for an ADMIN (system-wide) or a DEAN (their institute's programs),
 * read-only. A program_code only narrows a list: a code outside the user's scope is refused.
 */
class AdminAssistantTools extends AssistantToolset
{
    public function __construct(
        private readonly AssistantRecordsService $records,
        private readonly ApprovalService $approvals,
        private readonly ProgramService $programs,
    ) {}

    public function definitions(): array
    {
        return [
            self::tool('search_students', 'Find students in any program you oversee by name or student number, optionally only one program or one situation (pending approval, not assessed, unplaced, overdue weekly report, evaluation awaiting review, closed deployment).', [
                'query' => self::text('Part of a name or student number.'),
                'program_code' => self::text('A program code such as BSIT.', 20),
                'filter' => self::enum(AssistantRecordsService::STUDENT_FILTERS, 'Only students in this situation.'),
            ]),
            self::tool('get_student_summary', 'Everything about ONE student, by student number: profile, skills assessment status and skill levels, deployment and hours, evaluation status. With a month, also that month\'s Daily Time Record summary.', [
                'student_number' => self::text('The student number, e.g. 2023-00123.', 30),
                'month' => self::monthInput(),
            ], ['student_number']),
            self::tool('get_program_summary', 'Counts for one program (by code), or for every program you oversee when no code is given: coordinator, pending approvals, not assessed, unplaced, active / overdue / completed / closed deployments, evaluations to review.', [
                'program_code' => self::text('A program code such as BSIT. Leave out for all programs.', 20),
            ]),
            self::tool('list_pending_partner_approvals', 'Industry Partner registrations waiting for approval (oldest first).'),
            self::tool('get_partner_summary', 'One Industry Partner by company name: account status, intern slots, accepted programs, active interns count and map (geocode) status.', [
                'company_name' => self::text('The company name, or a unique part of it.', 150),
            ], ['company_name']),
        ];
    }

    /** @return array<string, mixed> */
    protected function searchStudents(User $user, array $input): array
    {
        $programId = isset($input['program_code']) ? $this->program($user, $input['program_code'])->id : null;

        return self::rows($this->records->searchStudents($user, $input['query'] ?? null, $input['filter'] ?? null, $programId));
    }

    /** @return array<string, mixed> */
    protected function getStudentSummary(User $user, array $input): array
    {
        return $this->records->studentSummary($user, $input['student_number'], self::month($input));
    }

    /** @return array<string, mixed> */
    protected function getProgramSummary(User $user, array $input): array
    {
        $programs = isset($input['program_code'])
            ? collect([$this->program($user, $input['program_code'])])
            : $this->programs->managedBy($user);

        return [
            'programs' => $programs->map(fn (Program $p) => $this->records->programStats($p))->values()->all(),
            'open_partner_slots_all_programs' => $this->records->openPartnerSlots(),
            'link' => "/{$user->role->value}/analytics",
        ];
    }

    /** @return array<string, mixed> */
    protected function listPendingPartnerApprovals(User $user, array $input): array
    {
        $page = $this->approvals->partners(['status' => UserStatus::Pending->value]);
        $rows = collect($page->items())->map(fn (IndustryPartner $p) => [
            'company' => $p->company_name,
            'city' => $p->city,
            'province' => $p->province->value,
            'registered_on' => $p->user?->created_at?->toDateString(),
            'link' => "/{$user->role->value}/approvals",
        ]);

        return ['rows' => $rows->take(self::maxRows())->all(), 'total' => $page->total(), 'truncated' => $page->total() > $rows->count()];
    }

    /** @return array<string, mixed> */
    protected function getPartnerSummary(User $user, array $input): array
    {
        $name = trim($input['company_name']);
        $base = fn () => IndustryPartner::query()->with(['user', 'programs']);
        $partner = $base()->whereRaw('lower(company_name) = ?', [mb_strtolower($name)])->first();

        if (! $partner) {
            $like = '%'.addcslashes($name, '%_\\').'%';
            $matches = $base()->where(fn (Builder $q) => $q->whereLike('company_name', $like))->limit(6)->get();
            if ($matches->count() > 1) {
                return ['ambiguous' => true, 'matches' => $matches->pluck('company_name')->all(), 'note' => 'Ask which company they mean.'];
            }
            $partner = $matches->first() ?? throw new ModelNotFoundException;
        }

        return [
            'company' => $partner->company_name,
            'account_status' => $partner->user?->status->value,
            'city' => $partner->city,
            'province' => $partner->province->value,
            'intern_slots' => $partner->intern_slots,
            'active_interns' => $partner->deployments()->where('status', DeploymentStatus::Active)->count(),
            'accepted_programs' => $partner->programs->sortBy('code')->pluck('code')->values()->all(),
            'geocode_status' => $partner->geocode_status->value,
            'link' => "/{$user->role->value}/accounts",
        ];
    }

    private function program(User $user, string $code): Program
    {
        return $this->programs->managedBy($user)->first(fn (Program $p) => mb_strtolower($p->code) === mb_strtolower(trim($code)))
            ?? self::fail("There is no program with the code {$code}.");
    }
}
