<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student's own skill levels and personality profile. Never answers or per-item marks.
 */
class StudentAssessmentResultsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return StudentAttemptResource::scrub([
            'skills' => $this->resource['skills'],
            'personality' => $this->resource['personality'],
        ]);
    }
}
