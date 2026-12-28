<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Student;
use App\Models\User;
use App\Support\SelectedSchoolYear;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who was placed where in a school year, and by which method: the Recommendations page of a past year.
 */
class PlacementHistoryService
{
    private const PER_PAGE = 15;

    /**
     * The viewed year's approved students in scope, by name, each with their placement that year.
     *
     * @param  array{search?: string|null, program_id?: int|string|null}  $filters  program_id: admin and dean only
     * @return LengthAwarePaginator<int, Student>
     */
    public function list(User $viewer, array $filters): LengthAwarePaginator
    {
        $ayStart = SelectedSchoolYear::ayStart();
        $scope = $viewer->programScope();
        $programId = $viewer->role->isAdminLevel() ? ($filters['program_id'] ?? null) : null;
        $search = trim($filters['search'] ?? '');
        $like = '%'.addcslashes($search, '%_\\').'%';
        $inYear = fn ($q) => $q->tap(fn ($q) => SelectedSchoolYear::limitDeploymentsTo($q, $ayStart));

        return Student::query()
            ->tap(fn (Builder $q) => SelectedSchoolYear::limitStudents($q, $ayStart))
            ->whereHas('user', fn (Builder $q) => $q
                ->where('role', UserRole::Student)
                ->whereIn('status', [UserStatus::Active, UserStatus::Inactive])
                ->when($scope !== null, fn (Builder $q) => $q->whereIn('program_id', $scope))
                ->when($programId, fn (Builder $q) => $q->where('program_id', (int) $programId)))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('student_number', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->whereLike('name', $like))
                ->orWhereHas('deployments', fn (Builder $d) => $inYear($d)
                    ->whereHas('industryPartner', fn (Builder $p) => $p->whereLike('company_name', $like)))))
            ->with([
                'user.program',
                // The latest one that wasn't withdrawn first.
                'deployments' => fn ($q) => $inYear($q)
                    ->orderByRaw('case when status = ? then 1 else 0 end', [DeploymentStatus::Withdrawn->value])
                    ->orderByDesc('start_date')->orderByDesc('id')
                    ->with('industryPartner'),
            ])
            ->orderBy(DB::table('users')->whereColumn('users.id', 'students.user_id')->select('users.name'))
            ->orderBy('students.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
