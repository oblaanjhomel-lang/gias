<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of RecommendationService::partnerMatchingSummary(): counts only, never per-student data.
 */
class PartnerMatchingSummaryResource extends JsonResource
{
    /**
     * @return array{program: array{code: string, name: string}, assessed_unplaced: int, good_fit: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'program' => [
                'code' => $this->resource['program']['code'],
                'name' => $this->resource['program']['name'],
            ],
            'placement_method' => $this->resource['placement_method'],
            'assessed_unplaced' => (int) $this->resource['assessed_unplaced'],
            'good_fit' => (int) $this->resource['good_fit'],
        ];
    }
}
