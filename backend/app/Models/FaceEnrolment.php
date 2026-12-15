<?php

namespace App\Models;

use App\Enums\FaceEnrolmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's enrolled face (photo check-in). `embedding` is the face template computed in the
 * browser, encrypted at rest; `photo_path` is the selfie on the private `local` disk.
 */
#[Fillable([
    'student_id', 'status', 'embedding', 'photo_path', 'consent_version', 'consented_at',
    'reviewed_by', 'reviewed_at', 'review_note',
])]
#[Hidden(['embedding', 'photo_path'])]
class FaceEnrolment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FaceEnrolmentStatus::class,
            'embedding' => 'encrypted:array',
            'consented_at' => 'datetime',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
