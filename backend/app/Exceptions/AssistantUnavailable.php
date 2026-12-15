<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The assistant can't answer now: turned off, or the Anthropic API failed (Module 11).
 * The client only ever sees the friendly message; never the key, headers or raw API body.
 */
class AssistantUnavailable extends RuntimeException
{
    public const MESSAGE = 'The assistant is unavailable right now. Please try again later.';

    public static function disabled(): self
    {
        return new self('The assistant is turned off right now. Please try again later.');
    }

    /** $reason is for our logs only (status code or exception class), never shown to users. */
    public static function apiFailed(string $reason): self
    {
        $e = new self(self::MESSAGE);
        $e->reason = $reason;

        return $e;
    }

    public string $reason = 'disabled';

    /** The conversation the unanswered question was saved in, so a retry continues it. */
    public ?int $conversationId = null;

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'conversation_id' => $this->conversationId,
        ], fn ($value) => $value !== null), 503);
    }

    /** Never report the raw exception (it could carry request details). */
    public function report(): bool
    {
        return true;
    }
}
