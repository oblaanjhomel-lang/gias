<?php

namespace App\Http\Resources;

use App\Enums\PlacementMethod;
use App\Models\PlacementPreference;
use App\Models\Skill;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student in the "awaiting placement" queue. `id` is the USER id.
 *
 * @mixin Student
 */
class PlacementStudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $deployment = $this->activeDeployment;

        return [
            'id' => $this->user_id,
            'name' => $this->user->name,
            'program' => $this->user->program?->code,
            'placement_method' => $this->user->program?->placement_method->value,
            'city' => $this->city,
            'top_skills' => $this->skills->take(3)->map(fn (Skill $s) => [
                'name' => $s->name,
                'level' => (int) $s->pivot->level,
            ])->values()->all(),
            'skills_count' => $this->skills->count(),
            // Student-preference programs: the student's choices, first choice first (company names).
            'preferences' => $this->user->program?->placement_method === PlacementMethod::StudentPreference
                ? $this->placementPreferences->map(fn (PlacementPreference $p) => $p->industryPartner->company_name)->values()->all()
                : [],
            // Module 5R: {status: none | in_progress | submitted | not_required, ready}
            'assessment' => $this->assessment_status,
            'placement' => $deployment ? [
                'deployment_id' => $deployment->id,
                'partner_id' => $deployment->industryPartner->user_id,
                'company_name' => $deployment->industryPartner->company_name,
            ] : null,
        ];
    }
}
