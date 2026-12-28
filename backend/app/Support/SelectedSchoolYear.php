<?php

namespace App\Support;

use App\Models\SchoolYear;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The past school year an admin, dean or coordinator is viewing (X-School-Year header, set per
 * request by the ApplySchoolYear middleware), and what belongs to a school year:
 *  - placements: started within it (1 Aug – 31 Jul, config gias.terms), or the student is enrolled in it;
 *  - students: enrolled in it, or placed within it (older students have no school year of their own).
 * A placement that runs over into the next school year is in both until its student is archived.
 */
final class SelectedSchoolYear
{
    public const HEADER = 'X-School-Year';

    public const ATTRIBUTE = 'past_school_year';

    /** The past year's first year (2025 = AY 2025–2026), or null when viewing the current one. */
    public static function past(): ?int
    {
        return request()->attributes->get(self::ATTRIBUTE);
    }

    /** The year being viewed: the past one selected, else the current one. */
    public static function ayStart(): int
    {
        return self::past() ?? self::currentAyStart();
    }

    /** Set by the admin; before that, today's. */
    public static function currentAyStart(): int
    {
        return SchoolYear::currentAyStart() ?? AcademicTerm::current()->ayStart;
    }

    /** "AY 2025–2026" */
    public static function label(int $ayStart): string
    {
        return sprintf('AY %d–%d', $ayStart, $ayStart + 1);
    }

    /**
     * Keep the viewed year's placements. For the current year: also every one still active, and
     * those of students who are still active. Unfiltered while no school year has been set.
     */
    public static function limitDeployments(Builder $query, string $table = 'deployments'): void
    {
        self::limitByStudent($query, $table, 'start_date', orActive: true);
    }

    /**
     * Keep the viewed year's recommendation ratings, by the day they were given (or the student's year).
     */
    public static function limitFeedback(Builder $query): void
    {
        self::limitByStudent($query, 'recommendation_feedback', 'created_at');
    }

    /** Keep the students of school year $ayStart. */
    public static function limitStudents(Builder $query, int $ayStart, string $table = 'students'): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereRaw("exists (select 1 from school_years sy where sy.id = {$table}.school_year_id and sy.ay_start = ?)", [$ayStart])
            ->orWhereRaw(
                "exists (select 1 from deployments yd where yd.student_id = {$table}.id and yd.start_date >= ? and yd.start_date < ?)",
                [self::startOf($ayStart), self::startOf($ayStart + 1)],
            ));
    }

    /** Keep placements that belong to school year $ayStart. */
    public static function limitDeploymentsTo(Builder $query, int $ayStart, string $table = 'deployments'): void
    {
        self::whereInYear($query, $table, 'start_date', $ayStart);
    }

    private static function limitByStudent(Builder $query, string $table, string $dateColumn, bool $orActive = false): void
    {
        $past = self::past();
        if ($past !== null) {
            self::whereInYear($query, $table, $dateColumn, $past);

            return;
        }

        $current = SchoolYear::currentAyStart();
        if ($current === null) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where("{$table}.{$dateColumn}", '>=', self::startOf($current))
            ->when($orActive, fn (Builder $q) => $q->orWhere("{$table}.status", 'active'))
            ->orWhereRaw(
                "exists (select 1 from students ys join users yu on yu.id = ys.user_id left join school_years sy on sy.id = ys.school_year_id where ys.id = {$table}.student_id and (yu.status = 'active' or sy.ay_start = ?))",
                [$current],
            ));
    }

    private static function whereInYear(Builder $query, string $table, string $dateColumn, int $ayStart): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q
                ->where("{$table}.{$dateColumn}", '>=', self::startOf($ayStart))
                ->where("{$table}.{$dateColumn}", '<', self::startOf($ayStart + 1)))
            ->orWhereRaw(
                "exists (select 1 from students ys join school_years sy on sy.id = ys.school_year_id where ys.id = {$table}.student_id and sy.ay_start = ?)",
                [$ayStart],
            ));
    }

    /** The first day of a school year (Y-m-d). */
    private static function startOf(int $ayStart): string
    {
        return AcademicTerm::ofYear($ayStart)[0]->start->toDateString();
    }
}
