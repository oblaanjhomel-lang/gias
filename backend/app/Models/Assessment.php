<?php

namespace App\Models;

use App\Enums\AssessmentKind;
use App\Enums\AssessmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a program's skills test or personality questionnaire. Only a draft can be
 * edited; a published or archived version is locked (changes need a new version).
 */
#[Fillable([
    'program_id', 'kind', 'version', 'title', 'instructions', 'time_limit_minutes',
    'beginner_min', 'intermediate_min', 'advanced_min', 'status', 'published_at', 'created_by',
])]
class Assessment extends Model
{
    protected $attributes = [
        'status' => 'draft',
        'beginner_min' => 40,
        'intermediate_min' => 60,
        'advanced_min' => 80,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssessmentKind::class,
            'status' => AssessmentStatus::class,
            'version' => 'integer',
            'time_limit_minutes' => 'integer',
            'beginner_min' => 'integer',
            'intermediate_min' => 'integer',
            'advanced_min' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === AssessmentStatus::Draft;
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return HasMany<AssessmentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(AssessmentItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<AssessmentAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
