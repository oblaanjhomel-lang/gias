<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Institute;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Institute Dean accounts, managed by the Admin only. One ACTIVE dean per institute.
 */
class DeanService
{
    public function __construct(private readonly AccountService $accounts) {}

    /**
     * @param  array{search?: string|null, status?: string|null}  $filters
     * @return array{deans: LengthAwarePaginator<int, User>, institutes_without_active_dean: Collection<int, Institute>}
     */
    public function list(array $filters): array
    {
        $search = trim($filters['search'] ?? '');
        $like = $this->accounts->containsPattern($search);

        $deans = User::query()
            ->where('role', UserRole::Dean)
            ->with('institute.programs')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('name', $like)
                ->orWhereLike('email', $like)
                ->orWhereHas('institute', fn (Builder $i) => $i->whereLike('name', $like)->orWhereLike('code', $like))))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return [
            'deans' => $deans,
            'institutes_without_active_dean' => Institute::query()
                ->whereDoesntHave('users', fn (Builder $q) => $q
                    ->where('role', UserRole::Dean)
                    ->where('status', UserStatus::Active))
                ->orderBy('code')
                ->get(),
        ];
    }

    /**
     * @return Collection<int, Institute>
     */
    public function institutes(): Collection
    {
        return Institute::query()->with('programs')->orderBy('code')->get();
    }

    /**
     * @param  array{name: string, email: string, institute_id: int}  $data
     */
    public function create(array $data): User
    {
        $dean = DB::transaction(function () use ($data) {
            $this->ensureInstituteIsFree((int) $data['institute_id']);

            return User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $this->accounts->randomPassword(),
                'role' => UserRole::Dean,
                'status' => UserStatus::Active,
                'institute_id' => $data['institute_id'],
            ]);
        });

        $this->accounts->sendSetPasswordLink($dean);

        return $dean->load('institute.programs');
    }

    /**
     * @param  array{name: string, email: string, institute_id: int, status?: string}  $data
     */
    public function update(User $actor, User $dean, array $data): User
    {
        $this->accounts->ensureManageable($actor, $dean);

        DB::transaction(function () use ($dean, $data) {
            $status = isset($data['status']) ? UserStatus::from($data['status']) : $dean->status;

            if ($status === UserStatus::Active) {
                $this->ensureInstituteIsFree((int) $data['institute_id'], $dean->id);
            }

            $dean->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'institute_id' => $data['institute_id'],
            ]);

            // One save: the "one active dean" index must never see the new institute with the old status.
            $status !== $dean->status ? $this->accounts->applyStatus($dean, $status) : $dean->save();
        });

        return $dean->load('institute.programs');
    }

    public function setStatus(User $actor, User $dean, UserStatus $status): User
    {
        $this->accounts->ensureManageable($actor, $dean);

        DB::transaction(function () use ($dean, $status) {
            if ($status === UserStatus::Active && $dean->institute_id !== null) {
                $this->ensureInstituteIsFree($dean->institute_id, $dean->id);
            }

            $this->accounts->applyStatus($dean, $status);
        });

        return $dean->load('institute.programs');
    }

    public function delete(User $actor, User $dean): void
    {
        $this->accounts->delete($actor, $dean);
    }

    /**
     * Locks the institute row so two concurrent requests can't both pass the check. Must run
     * inside a transaction.
     */
    private function ensureInstituteIsFree(int $instituteId, ?int $exceptUserId = null): void
    {
        $institute = Institute::query()->lockForUpdate()->findOrFail($instituteId);

        $taken = User::query()
            ->where('role', UserRole::Dean)
            ->where('status', UserStatus::Active)
            ->where('institute_id', $instituteId)
            ->when($exceptUserId, fn (Builder $q, int $id) => $q->whereKeyNot($id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'institute_id' => "{$institute->name} already has an active dean. Deactivate that account first.",
            ]);
        }
    }
}
