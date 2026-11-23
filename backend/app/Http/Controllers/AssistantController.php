<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendAssistantMessageRequest;
use App\Http\Resources\AssistantConversationResource;
use App\Http\Resources\AssistantReplyResource;
use App\Services\AssistantService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * GIAS Assistant (Module 11): send a message; the signed-in user's own conversations.
 * {conversation} is an id resolved inside AssistantService (another user's → 404).
 */
class AssistantController extends Controller
{
    public function __construct(private readonly AssistantService $assistantService) {}

    public function send(SendAssistantMessageRequest $request): AssistantReplyResource
    {
        $conversationId = $request->validated('conversation_id');

        return new AssistantReplyResource($this->assistantService->handle(
            $request->user(),
            $conversationId !== null ? (int) $conversationId : null,
            $request->validated('message'),
        ));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return AssistantConversationResource::collection($this->assistantService->conversations($request->user()));
    }

    public function show(Request $request, int $conversation): AssistantConversationResource
    {
        return new AssistantConversationResource($this->assistantService->show($request->user(), $conversation));
    }

    public function destroy(Request $request, int $conversation): Response
    {
        $this->assistantService->delete($request->user(), $conversation);

        return response()->noContent();
    }
}
