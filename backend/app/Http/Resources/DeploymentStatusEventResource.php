<?php

namespace App\Http\Resources;

use App\Models\DeploymentStatusEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One close / reopen of a deployment (monitoring history).
 *
 * @mixin DeploymentStatusEvent
 */
class DeploymentStatusEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'trigger' => $this->trigger,
            'reason' => $this->reason,
            'actor' => $this->actor?->name,
            'at' => $this->occurred_at->toIso8601String(),
            'snapshot' => $this->snapshot,
        ];
    }

    /**
     * The "reopened for corrections" banner shown to the coordinator, partner and student while
     * a reopen is the latest event. Reason, who and when only.
     *
     * @return array{reason: string|null, by: string|null, at: string}|null
     */
    public static function reopenBanner(?DeploymentStatusEvent $event): ?array
    {
        return $event ? [
            'reason' => $event->reason,
            'by' => $event->actor?->name,
            'at' => $event->occurred_at->toIso8601String(),
        ] : null;
    }
}
