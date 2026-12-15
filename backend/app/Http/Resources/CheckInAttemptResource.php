<?php

namespace App\Http\Resources;

use App\Models\DtrCheckIn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One photo check-in attempt: what was checked and what failed (never the photo or position).
 *
 * @mixin DtrCheckIn
 */
class CheckInAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slot' => $this->slot,
            'date' => $this->log_date->toDateString(),
            'time' => $this->localTime(),
            'attempted_at' => $this->attempted_at->toIso8601String(),
            'prompt' => $this->prompt,
            'liveness_passed' => $this->liveness_passed,
            'face_score' => $this->face_score,
            'face_passed' => $this->face_passed,
            'distance_m' => $this->distance_m,
            'accuracy_m' => $this->accuracy_m,
            'radius_m' => $this->radius_m,
            'location_passed' => $this->location_passed,
            'pin_confirmed' => $this->pin_confirmed,
            'flags' => $this->flags(),
            'verified' => $this->passed(),
        ];
    }
}
