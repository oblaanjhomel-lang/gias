<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One read-only tool call made while producing an assistant reply: ok | denied | error.
 */
#[Fillable(['assistant_message_id', 'tool_name', 'input', 'status', 'duration_ms', 'created_at'])]
class AssistantToolCall extends Model
{
    public const OK = 'ok';

    public const DENIED = 'denied';

    public const ERROR = 'error';

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input' => 'array',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AssistantMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AssistantMessage::class, 'assistant_message_id');
    }
}
