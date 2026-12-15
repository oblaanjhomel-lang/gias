<?php

namespace App\Http\Resources;

use App\Models\WeeklyReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WeeklyReport
 */
class WeeklyReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'deployment_id' => $this->deployment_id,
            'week_number' => $this->week_number,
            'period_start' => $this->period_start->toDateString(),
            'period_end' => $this->period_end->toDateString(),
            // Revision R5: the sum of the week's DTR entries, computed by the server.
            'total_hours' => (float) $this->total_hours,
            'tasks' => $this->tasks,
            'learnings' => $this->learnings,
            'status' => $this->status->value,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'signed_at' => $this->signed_at?->toIso8601String(),
            'signed_by' => $this->whenLoaded('signedBy', fn () => $this->signedBy?->name),
            'return_note' => $this->return_note,
            // Revision R5: the week's Daily Time Record (partner review, when loaded).
            'dtr_entries' => DtrEntryResource::collection($this->whenLoaded('dtrEntries')),
            // Partner lists: who wrote it (name and program only).
            'intern' => $this->whenLoaded('deployment', fn () => $this->deployment->relationLoaded('student') ? [
                'name' => $this->deployment->student->user->name,
                'program' => $this->deployment->student->user->program?->code,
            ] : null),
        ];
    }
}
