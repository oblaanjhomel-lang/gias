<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\PlacementMethod;
use App\Models\Deployment;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgramService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * @return Collection<int, Program>
     */
    public function all(): Collection
    {
        return Program::query()->orderBy('code')->get();
    }

    /**
     * The programs the actor manages (admin: all; dean: their institute's).
     *
     * @return Collection<int, Program>
     */
    public function managedBy(User $actor): Collection
    {
        $scope = $actor->programScope();

        return Program::query()
            ->when($scope !== null, fn (Builder $q) => $q->whereIn('id', $scope))
            ->orderBy('code')
            ->get();
    }

    /**
     * Admin (any program) or dean (their institute's): hours a student must have countersigned to complete OJT (validated 100–2000).
     */
    public function updateRequiredHours(User $actor, Program $program, int $hours): Program
    {
        $this->access->authorize($actor, $program->id);
        $program->update(['required_ojt_hours' => $hours]);

        return $program;
    }

    /**
     * The program's placement method, and whether it is locked: it can't change while any of
     * the program's students has an active placement (the term's placements are under way).
     *
     * @return array{program_id: int, program_code: string, placement_method: string, active_placements: int, locked: bool}
     */
    public function placementMethod(User $actor, int|string|null $programId): array
    {
        return $this->placementState($this->access->resolve($actor, $programId));
    }

    /**
     * Switch the method. Existing placements are kept. With gias.lock_placement_method on, 422
     * while the program has active placements.
     *
     * @return array{program_id: int, program_code: string, placement_method: string, active_placements: int, locked: bool}
     */
    public function updatePlacementMethod(User $actor, int|string|null $programId, string $method): array
    {
        $program = $this->access->resolve($actor, $programId);

        DB::transaction(function () use ($program, $method) {
            $program = Program::query()->lockForUpdate()->findOrFail($program->id);
            $active = $this->activePlacements($program);
            if ($this->lockEnabled() && $active > 0 && $program->placement_method->value !== $method) {
                throw ValidationException::withMessages([
                    'placement_method' => "{$program->code} has {$active} active ".($active === 1 ? 'placement' : 'placements')
                        .'. The placement method can be changed once none are active (for the next term).',
                ]);
            }
            $program->update(['placement_method' => PlacementMethod::from($method)]);
        });

        return $this->placementState($program->refresh());
    }

    /**
     * @return array{program_id: int, program_code: string, placement_method: string, active_placements: int, locked: bool}
     */
    private function placementState(Program $program): array
    {
        $active = $this->activePlacements($program);

        return [
            'program_id' => $program->id,
            'program_code' => $program->code,
            'placement_method' => $program->placement_method->value,
            'active_placements' => $active,
            'locked' => $this->lockEnabled() && $active > 0,
        ];
    }

    private function lockEnabled(): bool
    {
        return (bool) config('gias.lock_placement_method');
    }

    private function activePlacements(Program $program): int
    {
        return Deployment::query()
            ->where('status', DeploymentStatus::Active)
            ->whereHas('student.user', fn ($q) => $q->where('program_id', $program->id))
            ->count();
    }
}
