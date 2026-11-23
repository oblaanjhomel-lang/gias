<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramScopeRequest;
use App\Http\Requests\StoreProgramSkillRequest;
use App\Http\Requests\UpdateProgramSkillRequest;
use App\Http\Resources\ProgramSkillResource;
use App\Models\Skill;
use App\Services\ProgramSkillService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * A program's skills: its coordinator (own program) or an admin (program_id).
 */
class ProgramSkillController extends Controller
{
    public function __construct(private readonly ProgramSkillService $programSkills) {}

    public function index(ProgramScopeRequest $request): AnonymousResourceCollection
    {
        return ProgramSkillResource::collection($this->programSkills->list($request->user(), $request->validated('program_id')));
    }

    public function store(StoreProgramSkillRequest $request): ProgramSkillResource
    {
        return new ProgramSkillResource($this->programSkills->create($request->user(), $request->validated()));
    }

    public function update(UpdateProgramSkillRequest $request, Skill $skill): ProgramSkillResource
    {
        return new ProgramSkillResource($this->programSkills->update($request->user(), $skill, $request->validated()));
    }

    public function destroy(Request $request, Skill $skill): Response
    {
        $this->programSkills->delete($request->user(), $skill);

        return response()->noContent();
    }
}
