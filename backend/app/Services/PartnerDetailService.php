<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\Skill;
use App\Models\User;
use App\Support\SelectedSchoolYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One Industry Partner's details page, opened from the GIS map. Same visibility as the map:
 *  - admin, dean: any partner
 *  - coordinator: active partners (in a past school year: any partner that hosted their students that year)
 *  - student: active partners; no contacts, address, needed skills or interns
 *  - partner: only their own
 * In a past school year the interns are that year's, with how each placement ended, and
 * `filled` counts only the viewer's own students.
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

        $past = SelectedSchoolYear::past();
        $scope = $viewer->programScope();
        $partner = $partnerUser->industryPartner()
            ->with(['user', 'programs' => fn ($q) => $q->orderBy('code')])
            ->withCount($past === null
                ? 'activeDeployments as filled'
                : ['deployments as filled' => fn (Builder $q) => $q->where('status', '<>', DeploymentStatus::Withdrawn)
                    ->tap(fn (Builder $q) => SelectedSchoolYear::limitDeploymentsTo($q, $past))
                    ->when($scope !== null, fn (Builder $q) => $q->whereHas('student.user', fn (Builder $u) => $u->whereIn('program_id', $scope)))])
            ->firstOrFail();
        $full = $viewer->role !== UserRole::Student;

        return [
            'partner' => $partner,
            'filled' => (int) $partner->filled,
            'full' => $full,
            'programs' => $this->programs($partner, $full),
            'interns' => $full ? $this->interns($viewer, $partner, $past) : [],
        ];
    }

    private function ensureVisible(User $viewer, User $partnerUser): void
    {
        if ($viewer->role === UserRole::Partner && ! $viewer->is($partnerUser)) {
            throw new AccessDeniedHttpException('You can only view your own company.');
        }

        $past = SelectedSchoolYear::past();
        $scope = $viewer->programScope();
        if ($past !== null && ($partnerUser->industryPartner?->deployments()
            ->tap(fn ($q) => SelectedSchoolYear::limitDeploymentsTo($q, $past))
            ->when($scope !== null, fn (Builder $q) => $q->whereHas('student.user', fn (Builder $u) => $u->whereIn('program_id', $scope)))
            ->exists() ?? false)) {
            return;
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
     * Interns the viewer works with: the current ones, or everyone placed here in a past school year.
     *
     * @return list<array{id: int, name: string, program: string|null, start_date: string, status: string}>
     */
    private function interns(User $viewer, IndustryPartner $partner, ?int $past): array
    {
        $scope = $viewer->role === UserRole::Partner ? null : $viewer->programScope();

        return ($past === null ? $partner->activeDeployments() : $partner->deployments())
            ->when($past !== null, fn ($q) => $q->tap(fn ($q) => SelectedSchoolYear::limitDeploymentsTo($q, $past)))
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
                'status' => $d->status->value,
            ])->values()->all();
    }
}
