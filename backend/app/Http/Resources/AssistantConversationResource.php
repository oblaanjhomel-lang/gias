<?php

namespace App\Http\Resources;

use App\Models\AssistantConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the owner's conversations; with its text turns when they are loaded.
 *
 * @mixin AssistantConversation
 */
class AssistantConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'messages_count' => $this->whenCounted('messages'),
            'messages' => AssistantMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
