<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of a student's ranked partner choices (choice 1 = first choice) in a student-preference program.
 */
#[Fillable(['student_id', 'industry_partner_id', 'choice', 'submitted_at'])]
class PlacementPreference extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'choice' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<IndustryPartner, $this>
     */
    public function industryPartner(): BelongsTo
    {
        return $this->belongsTo(IndustryPartner::class);
    }
}
