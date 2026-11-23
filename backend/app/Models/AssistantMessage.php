<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plain text turn of an assistant conversation (user question or final assistant answer),
 * with the token usage of the API calls behind an assistant answer.
 */
#[Fillable([
    'assistant_conversation_id', 'role', 'content', 'model', 'stop_reason',
    'input_tokens', 'output_tokens', 'cache_creation_tokens', 'cache_read_tokens',
])]
class AssistantMessage extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_creation_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AssistantConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }

    /**
     * @return HasMany<AssistantToolCall, $this>
     */
    public function toolCalls(): HasMany
    {
        return $this->hasMany(AssistantToolCall::class);
    }
}
