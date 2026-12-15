<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Models\DtrEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One Daily Time Record day (Revision R5). Times are HH:MM (24-hour) or null; `editable` says
 * whether the signed-in STUDENT can still change it (always false for other roles).
 *
 * @mixin DtrEntry
 */
class DtrEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->log_date->toDateString(),
            'weekday' => $this->log_date->format('D'),
            'am_in' => $this->time('am_in'),
            'am_out' => $this->time('am_out'),
            'pm_in' => $this->time('pm_in'),
            'pm_out' => $this->time('pm_out'),
            'minutes' => $this->minutes,
            'hours' => round($this->minutes / 60, 2),
            'remarks' => $this->remarks,
            'late_entry' => $this->late_entry,
            'week_number' => $this->whenLoaded('weeklyReport', fn () => $this->weeklyReport->week_number),
            // Daily verification: verified (by the partner, or its week countersigned) / flagged / pending.
            'verification' => $this->whenLoaded('weeklyReport', fn () => $this->resource->verification()),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'flag_note' => $this->flagged_at !== null ? $this->flag_note : null,
            'editable' => $request->user()?->role === UserRole::Student
                && $this->relationLoaded('weeklyReport')
                && $this->resource->isEditable(),
        ];
    }
}
