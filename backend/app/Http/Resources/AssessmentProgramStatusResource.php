<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * {program_id, skills_published, personality_published, students_not_ready}.
 */
class AssessmentProgramStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'program_id' => $this->resource['program_id'],
            'skills_published' => $this->resource['skills_published'],
            'personality_published' => $this->resource['personality_published'],
            'students_not_ready' => $this->resource['students_not_ready'],
        ];
    }
}
