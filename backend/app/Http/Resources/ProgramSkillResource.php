<?php

namespace App\Http\Resources;

use App\Models\Skill;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A program skill with its usage: test items, partners needing it, students holding it.
 *
 * @mixin Skill
 */
class ProgramSkillResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program_id' => $this->program_id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'items_count' => $this->whenCounted('items'),
            'partners_count' => $this->whenCounted('partners'),
            'students_count' => $this->whenCounted('students'),
        ];
    }
}
