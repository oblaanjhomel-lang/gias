<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AssistantUsageService::usage(): aggregates per role per day and per role. No message content.
 */
class AssistantUsageResource extends JsonResource
{
    private const FIELDS = ['messages', 'input_tokens', 'output_tokens', 'cache_creation_tokens', 'cache_read_tokens', 'denied_tool_calls'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $numbers = fn (array $row) => array_map('intval', array_intersect_key($row, array_flip(self::FIELDS)));

        return [
            'from' => $this->resource['from'],
            'to' => $this->resource['to'],
            'days' => array_map(fn (array $r) => ['date' => $r['date'], 'role' => $r['role']] + $numbers($r), $this->resource['rows']),
            'by_role' => array_map(fn (array $r) => ['role' => $r['role']] + $numbers($r), $this->resource['totals']),
        ];
    }
}
