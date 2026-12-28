<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssistantUsageRequest;
use App\Http\Resources\AssistantUsageResource;
use App\Services\AssistantUsageService;

/**
 * Admin: GIAS Assistant messages, tokens and denied tool calls per role per day (no content).
 */
class AdminAssistantUsageController extends Controller
{
    public function __construct(private readonly AssistantUsageService $usageService) {}

    public function __invoke(AssistantUsageRequest $request): AssistantUsageResource
    {
        return new AssistantUsageResource($this->usageService->usage($request->user(), $request->validated('from'), $request->validated('to')));
    }
}
