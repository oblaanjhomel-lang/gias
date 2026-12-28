<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student's partner choices and what they can choose from (PlacementPreferenceService::forStudent()).
 */
class PlacementPreferencesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'placement_method' => $this->resource['placement_method'],
            'enabled' => $this->resource['enabled'],
            'max_choices' => $this->resource['max_choices'],
            'placement' => $this->resource['placement'],
            'submitted_at' => $this->resource['submitted_at'],
            'choices' => $this->resource['choices'],
            'options' => $this->resource['options'],
        ];
    }
}
