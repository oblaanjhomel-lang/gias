<?php

namespace App\Models;

use App\Enums\WeeklyReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One week of OJT. Revision R5: total_hours is the sum of the week's DTR entries (minutes / 60,
 * 2 decimals), always computed by WeeklyReportService::recomputeTotal(). tasks is null on a draft
 * the server created for a DTR entry, until the student writes them.
 */
#[Fillable([
    'deployment_id', 'week_number', 'period_start', 'period_end', 'total_hours',
    'tasks', 'learnings', 'status', 'submitted_at', 'signed_by', 'signed_at', 'return_note',
])]
class WeeklyReport extends Model
{
    protected $attributes = [
        'status' => 'draft',
        'total_hours' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_number' => 'integer',
            'period_start' => 'date',
            'period_end' => 'date',
            'total_hours' => 'decimal:2',
            'status' => WeeklyReportStatus::class,
            'submitted_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }

    /**
     * Revision R5: the week's Daily Time Record, by date.
     *
     * @return HasMany<DtrEntry, $this>
     */
    public function dtrEntries(): HasMany
    {
        return $this->hasMany(DtrEntry::class)->chaperone('weeklyReport')->orderBy('log_date');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }
}
