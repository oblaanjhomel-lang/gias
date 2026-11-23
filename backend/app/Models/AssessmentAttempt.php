<?php

namespace App\Models;

use App\Enums\AssessmentKind;
use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's single attempt at one assessment version. item_order / option_order hold the
 * student's shuffled order; results hold the per-skill levels or the trait profile.
 */
#[Fillable([
    'assessment_id', 'student_id', 'program_id', 'kind', 'status', 'started_at', 'expires_at',
    'submitted_at', 'auto_submitted', 'consent_at', 'item_order', 'option_order', 'score_percent',
    'results', 'voided_by', 'voided_at', 'void_reason',
])]
class AssessmentAttempt extends Model
{
    protected $attributes = [
        'status' => 'in_progress',
        'auto_submitted' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssessmentKind::class,
            'status' => AttemptStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'consent_at' => 'datetime',
            'voided_at' => 'datetime',
            'auto_submitted' => 'boolean',
            'item_order' => 'array',
            'option_order' => 'array',
            'results' => 'array',
            'score_percent' => 'float',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lessThanOrEqualTo(now());
    }

    /**
     * @return BelongsTo<Assessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return HasMany<AssessmentAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(AssessmentAnswer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
