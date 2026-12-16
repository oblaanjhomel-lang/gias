<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A program's placement method and whether it can be changed now (ProgramService::placementMethod()).
 */
class PlacementMethodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'program_id' => $this->resource['program_id'],
            'program_code' => $this->resource['program_code'],
            'placement_method' => $this->resource['placement_method'],
            'active_placements' => $this->resource['active_placements'],
            'locked' => $this->resource['locked'],
        ];
    }
}
