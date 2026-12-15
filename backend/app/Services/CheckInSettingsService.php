<?php

namespace App\Services;

use App\Models\CheckInSetting;
use App\Models\User;

/**
 * The single row of photo check-in settings. The allowed range is validated by
 * UpdateCheckInSettingsRequest.
 */
class CheckInSettingsService
{
    public const DEFAULT_RADIUS_M = 150;

    public const MIN_RADIUS_M = 100;

    public const MAX_RADIUS_M = 200;

    public function current(): CheckInSetting
    {
        return CheckInSetting::query()->oldest('id')->first()
            ?? CheckInSetting::create(['radius_m' => self::DEFAULT_RADIUS_M]);
    }

    public function update(User $actor, int $radiusM): CheckInSetting
    {
        $settings = $this->current();
        $settings->fill(['radius_m' => $radiusM, 'updated_by' => $actor->id])->save();

        return $settings->load('updatedBy');
    }
}
