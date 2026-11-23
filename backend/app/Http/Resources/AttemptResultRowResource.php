<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One student row of a program's test results (coordinator / admin): status
 * (not_started | in_progress | submitted | voided) and the attempt summary.
 */
class AttemptResultRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'student' => $this->resource['student'],
            'status' => $this->resource['status'],
            'attempt' => $this->resource['attempt'],
        ];
    }
}
