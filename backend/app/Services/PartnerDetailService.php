<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One Industry Partner's details page, opened from the GIS map. Same visibility as the map:
 *  - admin, dean: any partner
 *  - coordinator: active partners
 *  - student: active partners; no contacts, address, needed skills or interns
 *  - partner: only their own
 * Named interns are the viewer's own students (User::programScope()); a partner sees all of theirs.
 */
class PartnerDetailService
{
    /**
     * @return array{partner: IndustryPartner, filled: int, full: bool, programs: list<array<string, mixed>>, interns: list<array<string, mixed>>}
     */
    public function show(User $viewer, User $partnerUser): array
    {
        $this->ensureVisible($viewer, $partnerUser);

        $partner = $partnerUser->industryPartner()
            ->with(['user', 'programs' => fn ($q) => $q->orderBy('code')])
            ->withCount('activeDeployments as filled')
            ->firstOrFail();
        $full = $viewer->role !== UserRole::Student;

        return [
            'partner' => $partner,
            'filled' => (int) $partner->filled,
            'full' => $full,
            'programs' => $this->programs($partner, $full),
            'interns' => $full ? $this->interns($viewer, $partner) : [],
        ];
    }

    private function ensureVisible(User $viewer, User $partnerUser): void
    {
        if ($viewer->role === UserRole::Partner && ! $viewer->is($partnerUser)) {
            throw new AccessDeniedHttpException('You can only view your own company.');
        }

        $activeOnly = in_array($viewer->role, [UserRole::Coordinator, UserRole::Student], true);
        if ($activeOnly && $partnerUser->status !== UserStatus::Active) {
            throw new NotFoundHttpException('Partner not found.');
        }
    }

    /**
     * Accepted programs, with the active skills needed for each when $withSkills.
     *
     * @return list<array<string, mixed>>
     */
    private function programs(IndustryPartner $partner, bool $withSkills): array
    {
        $skills = $withSkills
            ? $partner->skills()->where('skills.is_active', true)->orderBy('skills.name')->get()->groupBy('pivot.program_id')
            : collect();

        return $partner->programs->map(fn (Program $program) => [
            'id' => $program->id,
            'code' => $program->code,
            'name' => $program->name,
            ...($withSkills ? ['skills' => $skills->get($program->id, new Collection)->map(fn (Skill $skill) => [
                'name' => $skill->name,
                'importance' => (int) $skill->pivot->importance,
            ])->values()->all()] : []),
        ])->values()->all();
    }

    /**
     * Current interns the viewer works with.
     *
     * @return list<array{id: int, name: string, program: string|null, start_date: string}>
     */
    private function interns(User $viewer, IndustryPartner $partner): array
    {
        $scope = $viewer->role === UserRole::Partner ? null : $viewer->programScope();

        return $partner->activeDeployments()
            ->with('student.user.program')
            ->when($scope !== null, fn (Builder $q) => $q
                ->whereHas('student.user', fn (Builder $u) => $u->whereIn('program_id', $scope)))
            ->get()
            ->sortBy('student.user.name')
            ->map(fn (Deployment $d) => [
                'id' => $d->id,
                'name' => $d->student->user->name,
                'program' => $d->student->user->program?->code,
                'start_date' => $d->start_date->toDateString(),
            ])->values()->all();
    }
}
