<?php

namespace App\Services;

use App\Exceptions\AssistantUnavailable;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * GIAS Assistant (Module 11): one user message in, one plain-text answer out. Claude never
 * touches the database: it only sees what the role's read-only tools return
 * (AssistantToolRegistry), scoped to the authenticated user. Only plain text turns are kept as
 * history; tool calls are logged separately.
 */
class AssistantService
{
    public const OVER_ROUNDS = 'I couldn\'t finish that. Try asking a narrower question.';

    public function __construct(
        private readonly AnthropicClient $client,
        private readonly AssistantToolRegistry $tools,
        private readonly AssistantPromptBuilder $prompts,
    ) {}

    /**
     * @return array{conversation: AssistantConversation, message: AssistantMessage}
     */
    public function handle(User $user, ?int $conversationId, string $text): array
    {
        if (! config('gias.assistant.enabled')) {
            throw AssistantUnavailable::disabled();
        }

        $text = trim($text);
        $max = (int) config('gias.assistant.max_input_chars');
        if ($text === '' || mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['message' => "Write a message of 1–{$max} characters."]);
        }
        if ($this->sentToday($user) >= (int) config('gias.assistant.daily_messages_per_user')) {
            throw new HttpException(429, 'You\'ve reached today\'s assistant limit.');
        }

        $conversation = $conversationId !== null
            ? $this->owned($user, $conversationId)
            : AssistantConversation::create(['user_id' => $user->id, 'title' => mb_substr($text, 0, 60)]);
        $history = $this->history($conversation);

        // The user's message is kept even when the API is unavailable.
        $conversation->messages()->create(['role' => AssistantMessage::USER, 'content' => $text]);
        $conversation->touch();
        $reply = $conversation->messages()->create(['role' => AssistantMessage::ASSISTANT, 'content' => '']);

        try {
            $answer = $this->converse($user, [...$history, ['role' => 'user', 'content' => $text]], $reply);
        } catch (AssistantUnavailable $e) {
            $reply->delete(); // its tool calls cascade
            $e->conversationId = $conversation->id;

            throw $e;
        }

        $reply->update($answer);

        return ['conversation' => $conversation, 'message' => $reply->refresh()];
    }

    /**
     * The tool loop: while Claude asks for tools (up to max_tool_rounds), run every tool_use
     * through the registry and answer with ONE user message of tool_result blocks.
     *
     * @param  list<array{role: string, content: mixed}>  $messages
     * @return array<string, mixed> the assistant message attributes
     */
    private function converse(User $user, array $messages, AssistantMessage $reply): array
    {
        $basePayload = [
            'model' => config('services.anthropic.model'),
            'max_tokens' => (int) config('gias.assistant.max_tokens'),
            'system' => $this->prompts->build($user),
            'tools' => $this->tools->toolsFor($user->role),
            'output_config' => ['effort' => config('gias.assistant.effort', 'low')],
        ];
        $usage = ['input_tokens' => 0, 'output_tokens' => 0, 'cache_creation_tokens' => 0, 'cache_read_tokens' => 0];
        $maxRounds = (int) config('gias.assistant.max_tool_rounds');
        $rounds = 0;

        while (true) {
            $response = $this->client->messages($basePayload + ['messages' => $messages]);
            $this->addUsage($usage, $response['usage'] ?? []);
            $stopReason = $response['stop_reason'] ?? null;

            if ($stopReason !== 'tool_use') {
                break;
            }
            if ($rounds >= $maxRounds) {
                return $this->answer(self::OVER_ROUNDS, $response, 'max_tool_rounds', $usage);
            }
            $rounds++;

            $messages[] = ['role' => 'assistant', 'content' => $this->replayable($response['content'])];
            $results = [];
            foreach ($response['content'] as $block) {
                if (($block['type'] ?? null) !== 'tool_use') {
                    continue;
                }
                $result = $this->tools->execute($user, (string) $block['name'], $block['input'] ?? [], $reply);
                $results[] = array_filter([
                    'type' => 'tool_result',
                    'tool_use_id' => $block['id'],
                    'content' => $result['content'],
                    'is_error' => $result['is_error'] ?: null,
                ], fn ($v) => $v !== null);
            }
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        $text = trim(implode("\n\n", array_map(
            fn (array $b) => $b['text'],
            array_filter($response['content'], fn (array $b) => ($b['type'] ?? null) === 'text'),
        )));

        return $this->answer($text !== '' ? $text : self::OVER_ROUNDS, $response, $stopReason, $usage);
    }

    /**
     * The assistant content to send back on the next round. The response was decoded into PHP
     * arrays, so a tool_use with no arguments has `input: []`, which would be re-encoded as a
     * JSON array; the API requires an object, so turn it back into `{}`. Other blocks
     * (text, thinking) are sent back unchanged.
     *
     * @param  list<array<string, mixed>>  $content
     * @return list<array<string, mixed>>
     */
    private function replayable(array $content): array
    {
        return array_map(function (array $block) {
            if (($block['type'] ?? null) === 'tool_use' && (! isset($block['input']) || $block['input'] === [])) {
                $block['input'] = (object) [];
            }

            return $block;
        }, $content);
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, int>  $usage
     * @return array<string, mixed>
     */
    private function answer(string $text, array $response, ?string $stopReason, array $usage): array
    {
        return ['content' => $text, 'model' => $response['model'] ?? null, 'stop_reason' => $stopReason] + $usage;
    }

    /**
     * @param  array<string, int>  $usage
     * @param  array<string, mixed>  $add
     */
    private function addUsage(array &$usage, array $add): void
    {
        $usage['input_tokens'] += (int) ($add['input_tokens'] ?? 0);
        $usage['output_tokens'] += (int) ($add['output_tokens'] ?? 0);
        $usage['cache_creation_tokens'] += (int) ($add['cache_creation_input_tokens'] ?? 0);
        $usage['cache_read_tokens'] += (int) ($add['cache_read_input_tokens'] ?? 0);
    }

    /**
     * The last history_messages plain text turns, oldest first, starting with a user turn and
     * alternating (consecutive turns of the same role are merged).
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(AssistantConversation $conversation): array
    {
        $turns = $conversation->messages()->getQuery()
            ->where('content', '<>', '')
            ->reorder()->orderByDesc('id')
            ->limit((int) config('gias.assistant.history_messages'))
            ->get(['role', 'content'])
            ->reverse()
            ->values();

        $messages = [];
        foreach ($turns as $turn) {
            if ($messages === [] && $turn->role !== AssistantMessage::USER) {
                continue;
            }
            $last = array_key_last($messages);
            if ($last !== null && $messages[$last]['role'] === $turn->role) {
                $messages[$last]['content'] .= "\n\n".$turn->content;
            } else {
                $messages[] = ['role' => $turn->role, 'content' => $turn->content];
            }
        }
        // The new user message follows: end on an assistant turn.
        if ($messages !== [] && $messages[array_key_last($messages)]['role'] === AssistantMessage::USER) {
            array_pop($messages);
        }

        return $messages;
    }

    private function sentToday(User $user): int
    {
        // Midnight on the local calendar, in the timezone timestamps are stored in (app.timezone).
        $since = CarbonImmutable::now(config('gias.local_timezone', 'Asia/Manila'))->startOfDay()->setTimezone(config('app.timezone'));

        return AssistantMessage::query()
            ->where('role', AssistantMessage::USER)
            ->where('created_at', '>=', $since)
            ->whereHas('conversation', fn ($q) => $q->where('user_id', $user->id))
            ->count();
    }

    // Conversations

    /** @throws ModelNotFoundException for another user's conversation */
    public function owned(User $user, int $conversationId): AssistantConversation
    {
        return AssistantConversation::query()->where('user_id', $user->id)->findOrFail($conversationId);
    }

    /**
     * @return Collection<int, AssistantConversation>
     */
    public function conversations(User $user): Collection
    {
        return AssistantConversation::query()
            ->where('user_id', $user->id)
            ->withCount(['messages' => fn ($q) => $q->where('content', '<>', '')])
            ->latest('updated_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();
    }

    public function show(User $user, int $conversationId): AssistantConversation
    {
        return $this->owned($user, $conversationId)
            ->load(['messages' => fn ($q) => $q->where('content', '<>', '')]);
    }

    public function delete(User $user, int $conversationId): void
    {
        $this->owned($user, $conversationId)->delete();
    }

    /** Delete conversations untouched for retention_days (gias:prune-assistant). */
    public function prune(): int
    {
        return AssistantConversation::query()
            ->where('updated_at', '<', now()->subDays((int) config('gias.assistant.retention_days')))
            ->delete();
    }
}
