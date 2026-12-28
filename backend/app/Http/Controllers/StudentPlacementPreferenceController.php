<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlacementPreferencesRequest;
use App\Http\Resources\PlacementPreferencesResource;
use App\Services\PlacementPreferenceService;
use Illuminate\Http\Request;

/**
 * Student: own partner choices (student-preference programs). Choosing places nobody; the
 * program's coordinator places by preference and confirms.
 */
class StudentPlacementPreferenceController extends Controller
{
    public function __construct(private readonly PlacementPreferenceService $preferenceService) {}

    public function show(Request $request): PlacementPreferencesResource
    {
        return new PlacementPreferencesResource($this->preferenceService->forStudent($request->user()));
    }

    public function update(UpdatePlacementPreferencesRequest $request): PlacementPreferencesResource
    {
        return new PlacementPreferencesResource($this->preferenceService->update(
            $request->user(),
            array_map('intval', $request->validated('partner_ids')),
        ));
    }
}
