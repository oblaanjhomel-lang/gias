<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A multiple-choice question about one of the program's skills: 2–6 options, exactly one correct.
 */
#[Fillable(['assessment_id', 'position', 'prompt', 'skill_id'])]
class AssessmentItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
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
