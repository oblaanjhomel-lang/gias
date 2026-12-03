<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student's own skill levels and overall %, or {submitted: false}. Never answers, correct
 * options or per-item marks.
 */
class StudentAssessmentResultsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->resource === null) {
            return ['submitted' => false];
        }

        return StudentAttemptResource::scrub(['submitted' => true] + $this->resource);
    }
}
