<?php

namespace App\Models;

use App\Enums\PersonalityTrait;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question. Skills items: a skill + 2–6 options, exactly one correct.
 * Personality items: a trait + reverse keying, answered on a 1–5 Likert scale.
 */
#[Fillable(['assessment_id', 'position', 'prompt', 'skill_id', 'trait', 'reverse_keyed'])]
class AssessmentItem extends Model
{
    protected $attributes = [
        'reverse_keyed' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'trait' => PersonalityTrait::class,
            'reverse_keyed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Assessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * @return BelongsTo<Skill, $this>
     */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /**
     * @return HasMany<AssessmentOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(AssessmentOption::class)->orderBy('position')->orderBy('id');
    }
}
