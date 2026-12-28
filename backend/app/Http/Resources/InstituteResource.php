<?php

namespace App\Http\Resources;

use App\Models\Institute;
use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Institute
 */
class InstituteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'programs' => $this->whenLoaded('programs', fn () => $this->programs
                ->sortBy('code')
                ->map(fn (Program $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])
                ->values()),
        ];
    }
}
