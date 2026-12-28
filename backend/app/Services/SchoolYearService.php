<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Deployment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Support\AcademicTerm;
use App\Support\SelectedSchoolYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * School years, set by the admin. Starting a new school year makes it current and:
 *  - archives (sets inactive) every active student of an earlier year who has no active
 *    placement: they can't sign in and leave the current lists; their records stay;
 *  - keeps earlier-year students who are still on an active placement until it ends
 *    (closed or withdrawn), then archives them (see archiveIfCarriedOver());
 *  - moves pending registrations into the new year.
 * New registrations join the current school year. The semester still follows the calendar.
 */
class SchoolYearService
{
    public function __construct(private readonly AccountService $accounts) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $current = SchoolYear::current()?->load('startedBy:id,name');
        $nextStart = ($current?->ay_start ?? AcademicTerm::current()->ayStart) + ($current ? 1 : 0);

        $counts = Student::query()
            ->join('users', 'users.id', '=', 'students.user_id')
            ->whereNotNull('students.school_year_id')
            ->groupBy('students.school_year_id')
            ->selectRaw("students.school_year_id, count(*) as total, count(*) filter (where users.status = 'active') as active, count(*) filter (where users.status = 'inactive') as archived, count(*) filter (where users.status = 'pending') as pending")
            ->get()
            ->keyBy('school_year_id');

        return [
            'current' => $current ? $this->yearRow($current, $counts) + [
                'term' => AcademicTerm::current()->toArray(),
                'started_by' => $current->startedBy?->name,
            ] : null,
            'next_ay_start' => $nextStart,
            'rollover' => $this->rolloverPreview(),
            'years' => SchoolYear::query()->orderByDesc('ay_start')->get()
                ->map(fn (SchoolYear $y) => $this->yearRow($y, $counts))->all(),
        ];
    }

    /**
     * The school years to choose from in the top bar, newest first: the current one, and every
     * earlier one the admin set or that has placements.
     *
     * @return SupportCollection<int, array{ay_start: int, label: string, is_current: bool}>
     */
    public function options(): SupportCollection
    {
        $current = SelectedSchoolYear::currentAyStart();

        return Deployment::query()->selectRaw("distinct date_trunc('month', start_date)::date as month")->toBase()->pluck('month')
            ->map(fn (string $month) => AcademicTerm::forDate($month)->ayStart)
            ->merge(SchoolYear::query()->pluck('ay_start'))
            ->push($current)
            ->unique()
            ->filter(fn (int $ayStart) => $ayStart <= $current)
            ->sortDesc()
            ->values()
            ->map(fn (int $ayStart) => [
                'ay_start' => $ayStart,
                'label' => SelectedSchoolYear::label($ayStart),
                'is_current' => $ayStart === $current,
            ]);
    }

    /**
     * Start school year $ayStart (later than the current one) and roll the students over.
     *
     * @return array{archived: int, carried: int, moved_pending: int}
     */
    public function start(User $admin, int $ayStart): array
    {
        $result = DB::transaction(function () use ($admin, $ayStart) {
            $current = SchoolYear::query()->where('is_current', true)->lockForUpdate()->first();
            if ($current && $ayStart <= $current->ay_start) {
                throw ValidationException::withMessages([
                    'ay_start' => "The new school year must come after the current one ({$current->label()}).",
                ]);
            }

            SchoolYear::query()->where('is_current', true)->update(['is_current' => false]);
            $year = SchoolYear::query()->firstOrNew(['ay_start' => $ayStart]);
            $year->fill(['is_current' => true, 'started_at' => now(), 'started_by' => $admin->id])->save();

            $earlier = fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereNull('school_year_id')->orWhere('school_year_id', '<>', $year->id));

            $movedPending = Student::query()
                ->tap($earlier)
                ->whereHas('user', fn (Builder $q) => $q->where('role', UserRole::Student)->where('status', UserStatus::Pending))
                ->update(['school_year_id' => $year->id]);

            $carried = Student::query()->tap($earlier)->whereHas('user', fn (Builder $q) => $this->activeStudent($q))
                ->whereHas('activeDeployment')->count();

            $archived = 0;
            Student::query()->tap($earlier)->whereHas('user', fn (Builder $q) => $this->activeStudent($q))
                ->whereDoesntHave('activeDeployment')
                ->with('user')
                ->get()
                ->each(function (Student $student) use (&$archived) {
                    $this->accounts->applyStatus($student->user, UserStatus::Inactive);
                    $archived++;
                });

            return ['archived' => $archived, 'carried' => $carried, 'moved_pending' => $movedPending];
        });
        SchoolYear::forgetCurrent(); // after commit, so no request caches the old year meanwhile

        return $result;
    }

    /**
     * start(), then the overview with what it did under `result` (one service call per request).
     *
     * @return array<string, mixed>
     */
    public function startAndDescribe(User $admin, int $ayStart): array
    {
        $result = $this->start($admin, $ayStart);

        return $this->overview() + ['result' => $result];
    }

    /**
     * A placement ended (closed or withdrawn): a student kept from an earlier school year only
     * for that placement is archived now.
     */
    public function archiveIfCarriedOver(Deployment $deployment): void
    {
        $student = $deployment->student()->with('user')->first();
        if (! $student || ! $this->isFromEarlierYear($student) || $student->user->status !== UserStatus::Active) {
            return;
        }
        if ($student->activeDeployment()->exists()) {
            return;
        }

        DB::transaction(fn () => $this->accounts->applyStatus($student->user, UserStatus::Inactive));
    }

    /**
     * A closed placement was reopened: an earlier-year student archived when it closed can sign
     * in again to finish it (they're archived again when it closes).
     */
    public function restoreIfReopened(Deployment $deployment): void
    {
        $student = $deployment->student()->with('user')->first();
        if ($student && $this->isFromEarlierYear($student) && $student->user->status === UserStatus::Inactive) {
            DB::transaction(fn () => $this->accounts->applyStatus($student->user, UserStatus::Active));
        }
    }

    /** The current school year's id, or null before the admin has set one. */
    public function currentId(): ?int
    {
        return SchoolYear::query()->where('is_current', true)->value('id');
    }

    private function isFromEarlierYear(Student $student): bool
    {
        $currentId = $this->currentId();

        return $currentId !== null && $student->school_year_id !== $currentId;
    }

    private function activeStudent(Builder $q): Builder
    {
        return $q->where('role', UserRole::Student)->where('status', UserStatus::Active);
    }

    /**
     * What starting a new school year would do now. A new year has no students yet, so every
     * active student counts as "earlier".
     *
     * @return array{archive: int, carry: int, move_pending: int}
     */
    private function rolloverPreview(): array
    {
        $active = fn () => Student::query()->whereHas('user', fn (Builder $q) => $this->activeStudent($q));

        return [
            'archive' => $active()->whereDoesntHave('activeDeployment')->count(),
            'carry' => $active()->whereHas('activeDeployment')->count(),
            'move_pending' => Student::query()
                ->whereHas('user', fn (Builder $q) => $q->where('role', UserRole::Student)->where('status', UserStatus::Pending))
                ->count(),
        ];
    }

    /**
     * @param  Collection<int, Student>  $counts  per school year id: total, active, archived, pending
     * @return array<string, mixed>
     */
    private function yearRow(SchoolYear $year, Collection $counts): array
    {
        $c = $counts->get($year->id);

        return [
            'id' => $year->id,
            'ay_start' => $year->ay_start,
            'label' => $year->label(),
            'is_current' => $year->is_current,
            'started_at' => $year->started_at?->toIso8601String(),
            'students' => [
                'total' => (int) ($c->total ?? 0),
                'active' => (int) ($c->active ?? 0),
                'archived' => (int) ($c->archived ?? 0),
                'pending' => (int) ($c->pending ?? 0),
            ],
        ];
    }
}
