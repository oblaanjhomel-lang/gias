<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A skill of ONE program (Module 5R), managed by that program's OJT Coordinator or an Admin.
 */
#[Fillable(['program_id', 'name', 'is_active'])]
class Skill extends Model
{
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * Partners that need this skill (pivot importance: 1 preferred, 2 required).
     *
     * @return BelongsToMany<IndustryPartner, $this>
     */
    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(IndustryPartner::class, 'partner_skill')->withPivot(['importance', 'program_id']);
    }

    /**
     * Students who have this skill (pivot level 1–3, from their skills assessment).
     *
     * @return BelongsToMany<Student, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_skill')->withPivot(['level', 'assessment_attempt_id']);
    }

    /**
     * @return HasMany<AssessmentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(AssessmentItem::class);
    }
}
