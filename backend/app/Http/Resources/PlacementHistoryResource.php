<?php

namespace App\Http\Resources;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student of a school year and their placement that year (PlacementHistoryService). `id` is the USER id.
 *
 * @mixin Student
 */
class PlacementHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $deployment = $this->deployments->first();
        $method = $deployment?->algorithm_used;

        return [
            'id' => $this->user_id,
            'name' => $this->user->name,
            'student_number' => $this->student_number,
            'program' => $this->user->program?->code,
            'placement' => $deployment ? [
                'deployment_id' => $deployment->id,
                'company_name' => $deployment->industryPartner->company_name,
                'city' => $deployment->industryPartner->city,
                'start_date' => $deployment->start_date->toDateString(),
                'status' => $deployment->status->value,
                // cos | wsm | fuzzy | random | preference | manual, or null (placed before this was recorded)
                'method' => $method,
                'rank' => in_array($method, ['cos', 'wsm', 'fuzzy'], true) ? $deployment->{"rank_{$method}"} : null,
            ] : null,
        ];
    }
}
