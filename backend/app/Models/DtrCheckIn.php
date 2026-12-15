<?php

namespace App\Models;

use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo check-in attempt for a DTR slot (kept for the audit trail, passing or not).
 */
#[Fillable([
    'deployment_id', 'log_date', 'slot', 'attempted_at', 'prompt', 'liveness_passed', 'face_score',
    'face_passed', 'location', 'accuracy_m', 'distance_m', 'radius_m', 'location_passed',
    'pin_confirmed', 'photo_path', 'user_agent',
])]
#[Hidden(['photo_path', 'location', 'user_agent'])]
class DtrCheckIn extends Model
{
    public const PROMPTS = ['blink', 'turn_left', 'turn_right'];

    /** Why an attempt isn't verified, in the order they are shown. */
    public const FLAGS = ['face', 'liveness', 'location', 'pin'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'attempted_at' => 'datetime',
            'liveness_passed' => 'boolean',
            'face_score' => 'float',
            'face_passed' => 'boolean',
            'location' => Point::class,
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'radius_m' => 'integer',
            'location_passed' => 'boolean',
            'pin_confirmed' => 'boolean',
        ];
    }

    /**
     * What failed: face (no match), liveness (prompt not done in time), location (outside the
     * radius, or no location), pin (the partner hasn't confirmed their pin). Empty = verified.
     *
     * @return list<string>
     */
    public function flags(): array
    {
        return array_values(array_filter([
            $this->face_passed ? null : 'face',
            $this->liveness_passed ? null : 'liveness',
            $this->location_passed ? null : 'location',
            $this->pin_confirmed ? null : 'pin',
        ]));
    }

    public function passed(): bool
    {
        return $this->flags() === [];
    }

    /** "08:02": the slot time this attempt gives, on the local clock. */
    public function localTime(): string
    {
        return $this->attempted_at->setTimezone(config('gias.local_timezone'))->format('H:i');
    }

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }
}
