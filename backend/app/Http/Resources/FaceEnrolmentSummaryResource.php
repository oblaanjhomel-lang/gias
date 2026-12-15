<?php

namespace App\Http\Resources;

use App\Models\FaceEnrolment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in student's photo check-in enrolment: the approved face, a submission waiting
 * for review, and the latest returned one (with the reason).
 */
class FaceEnrolmentSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = fn (?FaceEnrolment $enrolment) => $enrolment ? new FaceEnrolmentResource($enrolment) : null;

        return [
            'approved' => $item($this->resource['approved']),
            'pending' => $item($this->resource['pending']),
            'returned' => $item($this->resource['returned']),
            'consent_version' => config('gias.face.consent_version'),
        ];
    }
}
