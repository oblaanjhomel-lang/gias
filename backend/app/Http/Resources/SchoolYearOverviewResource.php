<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin's school year screen (SchoolYearService::overview()), plus what the last start did.
 */
class SchoolYearOverviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'current' => $this->resource['current'],
            'next_ay_start' => $this->resource['next_ay_start'],
            'rollover' => $this->resource['rollover'],
            'years' => $this->resource['years'],
            'result' => $this->resource['result'] ?? null,
        ];
    }
}
