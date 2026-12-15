<?php

namespace App\Http\Resources;

use App\Models\FaceEnrolment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A face enrolment, never its template. The selfie is fetched separately (GET
 * /api/face-enrolments/{id}/photo) while has_photo is true.
 *
 * @mixin FaceEnrolment
 */
class FaceEnrolmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'has_photo' => $this->photo_path !== null,
            'consent_version' => $this->consent_version,
            'consented_at' => $this->consented_at->toIso8601String(),
            'submitted_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            // The review queue loads the student.
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->user->id,
                'name' => $this->student->user->name,
                'email' => $this->student->user->email,
                'student_number' => $this->student->student_number,
                'program' => $this->student->user->program?->code,
            ]),
        ];
    }
}
