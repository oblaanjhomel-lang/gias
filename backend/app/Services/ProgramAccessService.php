<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Program;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Program scope for the Module 5R coordinator/admin screens: an active coordinator works on
 * their own program only; an admin names the program (program_id), and so does a dean, within their institute.
 */
class ProgramAccessService
{
    /**
     * The program the actor works on. Admin / dean: $programId is required. Coordinator: their own
     * program; naming another program is a 403.
     */
    public function resolve(User $actor, int|string|null $programId): Program
    {
        if ($actor->role->isAdminLevel()) {
            if ($programId === null || $programId === '') {
                throw ValidationException::withMessages(['program_id' => 'Choose a program.']);
            }

            $program = Program::query()->findOrFail((int) $programId);
            $this->authorize($actor, $program->id);

            return $program;
        }

        $own = $this->ownProgramId($actor);
        if ($programId !== null && $programId !== '' && (int) $programId !== $own) {
            throw new AuthorizationException('You can only manage your own program.');
        }

        return Program::query()->findOrFail($own);
    }

    /**
     * 403 unless the actor may manage $programId.
     */
    public function authorize(User $actor, int $programId): void
    {
        if ($actor->role === UserRole::Admin) {
            return;
        }

        if ($actor->role === UserRole::Dean) {
            if ($actor->status !== UserStatus::Active || ! $actor->managesProgram($programId)) {
                throw new AuthorizationException('You can only manage programs in your institute.');
            }

            return;
        }

        if ($this->ownProgramId($actor) !== $programId) {
            throw new AuthorizationException('You can only manage your own program.');
        }
    }

    private function ownProgramId(User $actor): int
    {
        if ($actor->role !== UserRole::Coordinator || $actor->status !== UserStatus::Active || $actor->program_id === null) {
            throw new AuthorizationException('Only an active OJT Coordinator or an Admin can do this.');
        }

        return (int) $actor->program_id;
    }
}
