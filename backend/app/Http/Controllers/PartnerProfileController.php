<?php

namespace App\Http\Controllers;

use App\Http\Requests\PartnerProgramQueryRequest;
use App\Http\Requests\UpdatePartnerProgramsRequest;
use App\Http\Requests\UpdatePartnerSkillsRequest;
use App\Http\Requests\UpdateTraitPreferencesRequest;
use App\Http\Resources\PartnerProgramResource;
use App\Http\Resources\SkillSelectionResource;
use App\Http\Resources\TraitPreferencesResource;
use App\Services\PartnerProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in partner's matching profile: accepted programs, needed skills per program,
 * preferred traits.
 */
class PartnerProfileController extends Controller
{
    public function __construct(private readonly PartnerProfileService $profile) {}

    public function programs(Request $request): AnonymousResourceCollection
    {
        return PartnerProgramResource::collection($this->profile->programs($request->user()));
    }

    public function updatePrograms(UpdatePartnerProgramsRequest $request): AnonymousResourceCollection
    {
        return PartnerProgramResource::collection(
            $this->profile->syncPrograms($request->user(), $request->validated('program_ids')),
        );
    }

    /** data = the needs for that program; meta.available = the program's active skills. */
    public function skills(PartnerProgramQueryRequest $request): AnonymousResourceCollection
    {
        $result = $this->profile->skills($request->user(), (int) $request->validated('program_id'));

        return SkillSelectionResource::collection($result['selected'])->additional(['meta' => ['available' => $result['available']]]);
    }

    public function updateSkills(UpdatePartnerSkillsRequest $request): AnonymousResourceCollection
    {
        $result = $this->profile->syncSkills(
            $request->user(),
            (int) $request->validated('program_id'),
            $request->validated('skills'),
        );

        return SkillSelectionResource::collection($result['selected'])->additional(['meta' => ['available' => $result['available']]]);
    }

    public function traits(Request $request): TraitPreferencesResource
    {
        return new TraitPreferencesResource($this->profile->traits($request->user()));
    }

    public function updateTraits(UpdateTraitPreferencesRequest $request): TraitPreferencesResource
    {
        return new TraitPreferencesResource($this->profile->syncTraits($request->user(), $request->validated('traits')));
    }
}
