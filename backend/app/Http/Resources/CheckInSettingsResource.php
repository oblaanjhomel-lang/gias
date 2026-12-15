<?php

namespace App\Http\Resources;

use App\Models\CheckInSetting;
use App\Services\CheckInSettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CheckInSetting
 */
class CheckInSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'radius_m' => $this->radius_m,
            'min_radius_m' => CheckInSettingsService::MIN_RADIUS_M,
            'max_radius_m' => CheckInSettingsService::MAX_RADIUS_M,
            'default_radius_m' => CheckInSettingsService::DEFAULT_RADIUS_M,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_by' => $this->updatedBy?->name,
        ];
    }
}
