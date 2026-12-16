<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A program a partner accepts interns from: {id, code, name}.
 */
class PartnerProgramResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'code' => $this->resource['code'],
            'name' => $this->resource['name'],
            'placement_method' => $this->resource['placement_method'],
        ];
    }
}
