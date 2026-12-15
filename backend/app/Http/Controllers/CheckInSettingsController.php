<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCheckInSettingsRequest;
use App\Http\Resources\CheckInSettingsResource;
use App\Services\CheckInSettingsService;

class CheckInSettingsController extends Controller
{
    public function __construct(private readonly CheckInSettingsService $settingsService) {}

    public function show(): CheckInSettingsResource
    {
        return new CheckInSettingsResource($this->settingsService->current()->load('updatedBy'));
    }

    public function update(UpdateCheckInSettingsRequest $request): CheckInSettingsResource
    {
        return new CheckInSettingsResource(
            $this->settingsService->update($request->user(), (int) $request->validated('radius_m')),
        );
    }
}
