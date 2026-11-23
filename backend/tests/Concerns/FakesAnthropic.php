<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Fakes the Anthropic Messages endpoint for the GIAS Assistant tests. The real API is never
 * called: Http::preventStrayRequests() makes any unexpected request fail the test.
 */
trait FakesAnthropic
{
    protected const FAKE_KEY = 'sk-ant-test-SECRET-KEY-do-not-leak';

    protected function setUpAnthropic(): void
    {
        config(['services.anthropic.key' => self::FAKE_KEY, 'services.anthropic.model' => 'claude-haiku-5-5']);
        Http::preventStrayRequests();
    }

    /**
     * @param  list<array<string, mixed>>  $responses  Messages API bodies, in order
     */
    protected function fakeAnthropic(array $responses): void
    {
        $sequence = Http::sequence();
        foreach ($responses as $response) {
            $sequence->push($response, 200);
        }
        Http::fake(['api.anthropic.com/*' => $sequence]);
    }

    /** The same text answer for every request. */
    protected function fakeAnthropicText(string $text = 'Here you go.'): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->textMessage($text), 200)]);
    }

    /**
     * @param  array<string, int>  $usage
     * @return array<string, mixed>
     */
    protected function textMessage(string $text, array $usage = []): array
    {
        return [
            'id' => 'msg_text', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn',
            'usage' => $usage + ['input_tokens' => 10, 'output_tokens' => 5, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ];
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $calls  [tool name, input] pairs
     * @param  array<string, int>  $usage
     * @return array<string, mixed>
     */
    protected function toolUseMessage(array $calls, array $usage = []): array
    {
        $content = [['type' => 'text', 'text' => 'Let me check.']];
        foreach ($calls as $i => [$name, $input]) {
            $content[] = ['type' => 'tool_use', 'id' => "toolu_{$i}_".md5($name.json_encode($input)), 'name' => $name, 'input' => (object) $input];
        }

        return [
            'id' => 'msg_tool', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => $content,
            'stop_reason' => 'tool_use',
            'usage' => $usage + ['input_tokens' => 10, 'output_tokens' => 5, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ];
    }

    /**
     * Request bodies sent to the Messages API, in order.
     *
     * @return list<array<string, mixed>>
     */
    protected function sentPayloads(): array
    {
        return Http::recorded()
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'api.anthropic.com'))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values()
            ->all();
    }

    /**
     * The tool_result blocks of the last request.
     *
     * @return list<array<string, mixed>>
     */
    protected function lastToolResults(): array
    {
        $payloads = $this->sentPayloads();
        $last = end($payloads);
        $message = end($last['messages']);

        return array_values(array_filter((array) $message['content'], fn ($b) => is_array($b) && ($b['type'] ?? null) === 'tool_result'));
    }

    protected function recordedRequest(int $index = 0): Request
    {
        return Http::recorded()->values()[$index][0];
    }
}
