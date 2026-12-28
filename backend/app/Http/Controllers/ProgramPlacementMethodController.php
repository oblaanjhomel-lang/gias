<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramScopeRequest;
use App\Http\Requests\UpdatePlacementMethodRequest;
use App\Http\Resources\PlacementMethodResource;
use App\Services\ProgramService;

/**
 * A program's placement method (skills / random draw). Coordinator: own program; admin: any.
 */
class ProgramPlacementMethodController extends Controller
{
    public function __construct(private readonly ProgramService $programService) {}

    public function show(ProgramScopeRequest $request): PlacementMethodResource
    {
        return new PlacementMethodResource($this->programService->placementMethod($request->user(), $request->validated('program_id')));
    }

    public function update(UpdatePlacementMethodRequest $request): PlacementMethodResource
    {
        return new PlacementMethodResource($this->programService->updatePlacementMethod(
            $request->user(),
            $request->validated('program_id'),
            $request->validated('placement_method'),
        ));
    }
}
