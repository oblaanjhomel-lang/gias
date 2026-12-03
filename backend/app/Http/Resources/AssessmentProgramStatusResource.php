<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * {program_id, published, students_not_ready}.
 */
class AssessmentProgramStatusResource extends JsonResource
{
    /**
     * @return array{program_id: int, published: bool, students_not_ready: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'program_id' => $this->resource['program_id'],
            'published' => $this->resource['published'],
            'students_not_ready' => $this->resource['students_not_ready'],
        ];
    }
}
