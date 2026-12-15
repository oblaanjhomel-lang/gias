<?php

namespace App\Models;

use App\Enums\DeploymentStatus;
use App\Enums\WeeklyReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day of a student's Daily Time Record (Revision R5): AM and PM arrival / departure pairs.
 * `minutes` is always computed by DtrService. Belongs to the weekly report of the week that
 * contains log_date (same week periods as Module 6).
 */
#[Fillable([
    'deployment_id', 'weekly_report_id', 'log_date', 'am_in', 'am_out', 'pm_in', 'pm_out',
    'minutes', 'remarks', 'late_entry', 'verified_at', 'verified_by', 'flag_note', 'flagged_at', 'flagged_by',
    'am_in_check_in_id', 'am_out_check_in_id', 'pm_in_check_in_id', 'pm_out_check_in_id',
])]
class DtrEntry extends Model
{
    public const TIME_FIELDS = ['am_in', 'am_out', 'pm_in', 'pm_out'];

    public const VERIFIED = 'verified';

    public const FLAGGED = 'flagged';

    public const PENDING = 'pending';

    /** The photo check-in behind each slot (see checkInFor()); eager-load these for lists. */
    public const CHECK_IN_RELATIONS = ['amInCheckIn', 'amOutCheckIn', 'pmInCheckIn', 'pmOutCheckIn'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'minutes' => 'integer',
            'late_entry' => 'boolean',
            'verified_at' => 'datetime',
            'flagged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * verified: the partner verified this day, countersigned its week, or every time of the day
     * came from a verified photo check-in; flagged: the partner asked the student to fix it (this
     * wins over the photo check-ins); pending: none of these. Needs weeklyReport (or loads it).
     */
    public function verification(): string
    {
        if ($this->verified_at !== null || $this->weeklyReport->status === WeeklyReportStatus::Signed) {
            return self::VERIFIED;
        }
        if ($this->flagged_at !== null) {
            return self::FLAGGED;
        }

        return $this->photoVerified() ? self::VERIFIED : self::PENDING;
    }

    /**
     * Every time logged this day came from a verified photo check-in, so the partner doesn't need
     * to check it (it stays editable for the student; an edited time becomes manual).
     */
    public function photoVerified(): bool
    {
        $filled = array_filter(self::TIME_FIELDS, fn (string $slot) => $this->time($slot) !== null);

        return $filled !== [] && collect($filled)->every(fn (string $slot) => $this->checkInFor($slot)?->passed() === true);
    }

    /**
     * The photo check-in a slot's time came from, or null when it was typed by hand.
     * Needs the four {slot}CheckIn relations loaded (or loads them).
     */
    public function checkInFor(string $slot): ?DtrCheckIn
    {
        return $this->getAttribute("{$slot}_check_in_id") === null ? null : $this->{self::checkInRelation($slot)};
    }

    /** am_in → amInCheckIn */
    public static function checkInRelation(string $slot): string
    {
        return lcfirst(str_replace('_', '', ucwords($slot, '_'))).'CheckIn';
    }

    /**
     * @return BelongsTo<DtrCheckIn, $this>
     */
    public function amInCheckIn(): BelongsTo
    {
        return $this->belongsTo(DtrCheckIn::class, 'am_in_check_in_id');
    }

    /**
     * @return BelongsTo<DtrCheckIn, $this>
     */
    public function amOutCheckIn(): BelongsTo
    {
        return $this->belongsTo(DtrCheckIn::class, 'am_out_check_in_id');
    }

    /**
     * @return BelongsTo<DtrCheckIn, $this>
     */
    public function pmInCheckIn(): BelongsTo
    {
        return $this->belongsTo(DtrCheckIn::class, 'pm_in_check_in_id');
    }

    /**
     * @return BelongsTo<DtrCheckIn, $this>
     */
    public function pmOutCheckIn(): BelongsTo
    {
        return $this->belongsTo(DtrCheckIn::class, 'pm_out_check_in_id');
    }

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }

    /**
     * @return BelongsTo<WeeklyReport, $this>
     */
    public function weeklyReport(): BelongsTo
    {
        return $this->belongsTo(WeeklyReport::class);
    }

    /** "08:00" from a stored time ("08:00:00"), or null. */
    public function time(string $field): ?string
    {
        $value = $this->getAttribute($field);

        return $value === null ? null : substr((string) $value, 0, 5);
    }

    /**
     * The student may still change it: its week is draft / returned, the partner hasn't verified
     * the day, and the deployment is active (or completed with this week returned, e.g. unlocked by
     * Revision R3). Needs weeklyReport and deployment loaded (or loads them).
     */
    public function isEditable(): bool
    {
        $report = $this->weeklyReport;
        $deployment = $this->deployment;

        if (! $report->status->isEditable() || $this->verified_at !== null) {
            return false;
        }

        return $deployment->status === DeploymentStatus::Active
            || ($deployment->status === DeploymentStatus::Completed && $report->status === WeeklyReportStatus::Returned);
    }
}
