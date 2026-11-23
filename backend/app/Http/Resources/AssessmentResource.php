<?php

namespace App\Http\Resources;

use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Models\AssessmentOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A test version for its builder (coordinator / admin). Includes the correct answers, so it
 * is NEVER used on student routes (see StudentAttemptResource).
 *
 * @mixin Assessment
 */
class AssessmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program' => $this->whenLoaded('program', fn () => ['id' => $this->program->id, 'code' => $this->program->code, 'name' => $this->program->name]),
            'program_id' => $this->program_id,
            'kind' => $this->kind->value,
            'version' => $this->version,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'time_limit_minutes' => $this->time_limit_minutes,
            'beginner_min' => $this->beginner_min,
            'intermediate_min' => $this->intermediate_min,
            'advanced_min' => $this->advanced_min,
            'status' => $this->status->value,
            'locked' => ! $this->isDraft(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'items_count' => $this->whenCounted('items'),
            'attempts_count' => $this->whenCounted('attempts'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (AssessmentItem $item) => [
                'id' => $item->id,
                'position' => $item->position,
                'prompt' => $item->prompt,
                'skill' => $item->skill ? ['id' => $item->skill->id, 'name' => $item->skill->name, 'is_active' => $item->skill->is_active] : null,
                'trait' => $item->trait?->value,
                'reverse_keyed' => $item->reverse_keyed,
                'options' => $item->options->map(fn (AssessmentOption $o) => [
                    'id' => $o->id,
                    'position' => $o->position,
                    'label' => $o->label,
                    'is_correct' => $o->is_correct,
                ])->all(),
            ])->all()),
        ];
    }
}
