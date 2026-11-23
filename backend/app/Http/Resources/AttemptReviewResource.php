<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The coordinator / admin review of one attempt (AttemptReviewService::show), with the correct
 * answers and each answer's correctness. Never used on student routes.
 */
class AttemptReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
