<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of PartnerHostingHistoryService::history(): counts only, never per-student data.
 */
class HostingHistoryRowResource extends JsonResource
{
    /**
     * @return array{term_key: string, term_label: string, program: array{code: string, name: string}, hosted: int, completed: int, withdrawn: int, active: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'term_key' => $this->resource['term_key'],
            'term_label' => $this->resource['term_label'],
            'program' => [
                'code' => $this->resource['program']['code'],
                'name' => $this->resource['program']['name'],
            ],
            'hosted' => (int) $this->resource['hosted'],
            'completed' => (int) $this->resource['completed'],
            'withdrawn' => (int) $this->resource['withdrawn'],
            'active' => (int) $this->resource['active'],
        ];
    }
}
