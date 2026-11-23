<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AssistantService::handle(): {conversation_id, message: {id, content, created_at}}.
 */
class AssistantReplyResource extends JsonResource
{
    /** Top-level {conversation_id, message}, as the widget expects. */
    public static $wrap = null;

    /**
     * @return array{conversation_id: int, message: array{id: int, content: string, created_at: string|null}}
     */
    public function toArray(Request $request): array
    {
        $message = $this->resource['message'];

        return [
            'conversation_id' => $this->resource['conversation']->id,
            'message' => [
                'id' => $message->id,
                'content' => $message->content,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ];
    }
}
