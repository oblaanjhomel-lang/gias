<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who should hear about something. Shared by RegistrationService (the confirmation message)
 * and the notification listeners.
 */
class RecipientService
{
    public const PROGRAM_COORDINATOR = "your program's OJT Coordinator";

    public const ADMIN = 'the GIAS Admin';

    /**
     * @return Collection<int, User>
     */
    public function activeAdmins(): Collection
    {
        return User::query()->where('role', UserRole::Admin)->where('status', UserStatus::Active)->get();
    }

    /**
     * Every active admin and dean: they all review Industry Partner registrations.
     *
     * @return Collection<int, User>
     */
    public function partnerReviewers(): Collection
    {
        return User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::Dean])
            ->where('status', UserStatus::Active)
            ->get();
    }

    /**
     * Who oversees a program: every active admin, and the active dean of its institute.
     *
     * @return Collection<int, User>
     */
    public function programOverseers(?int $programId): Collection
    {
        $deans = $programId === null ? new Collection : User::query()
            ->where('role', UserRole::Dean)
            ->where('status', UserStatus::Active)
            ->whereIn('institute_id', Program::query()->whereKey($programId)->select('institute_id'))
            ->get();

        return $this->activeAdmins()->merge($deans);
    }

    public function programCoordinator(?int $programId): ?User
    {
        if ($programId === null) {
            return null;
        }

        return User::query()
            ->where('role', UserRole::Coordinator)
            ->where('status', UserStatus::Active)
            ->where('program_id', $programId)
            ->first();
    }

    /**
     * The program's active coordinator, or its overseers (admins and the institute's
     * dean) when it has none.
     *
     * @return Collection<int, User>
     */
    public function programReviewers(?int $programId): Collection
    {
        $coordinator = $this->programCoordinator($programId);

        return $coordinator ? new Collection([$coordinator]) : $this->programOverseers($programId);
    }

    /**
     * Reviewers of a new registration and how the registrant should be told about them.
     * Students: their program's coordinator (or its overseers). Partners: admins and deans.
     *
     * @return array{users: Collection<int, User>, label: string}
     */
    public function registrationReviewers(User $registrant): array
    {
        if ($registrant->role !== UserRole::Student) {
            return ['users' => $this->partnerReviewers(), 'label' => self::ADMIN];
        }

        $coordinator = $this->programCoordinator($registrant->program_id);

        return $coordinator
            ? ['users' => new Collection([$coordinator]), 'label' => self::PROGRAM_COORDINATOR]
            : ['users' => $this->programOverseers($registrant->program_id), 'label' => self::ADMIN];
    }

    /** "/admin/{section}" for admins, "/dean/{section}" for deans, "/coordinator/{section}" for coordinators. */
    public function reviewPath(User $reviewer, string $section): string
    {
        return "/{$reviewer->role->value}/{$section}";
    }
}
