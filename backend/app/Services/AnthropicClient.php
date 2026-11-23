<?php

namespace App\Services;

use App\Exceptions\AssistantUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Minimal Messages API client (Module 11). Raw HTTP through Laravel's Http client so tests can
 * Http::fake() it. Every request uses automatic prompt caching (top-level cache_control).
 * 429 / 529 are retried once after 2 s; any other failure throws AssistantUnavailable. The key,
 * headers and raw response body never reach the caller or the logs.
 */
class AnthropicClient
{
    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    /**
     * @param  array<string, mixed>  $payload  model, max_tokens, system, messages, tools, …
     * @return array<string, mixed> the decoded Message
     */
    public function messages(array $payload): array
    {
        $key = (string) config('services.anthropic.key');
        if ($key === '') {
            $this->fail('no_api_key');
        }

        $payload['cache_control'] = ['type' => 'ephemeral'];

        $response = $this->send($key, $payload);
        if ($response !== null && in_array($response->status(), [429, 529], true)) {
            Sleep::for(2)->seconds();
            $response = $this->send($key, $payload);
        }

        if ($response === null) {
            $this->fail('connection');
        }
        if (! $response->successful()) {
            $this->fail('http_'.$response->status());
        }

        $message = $response->json();
        if (! is_array($message) || ! isset($message['content']) || ! is_array($message['content'])) {
            $this->fail('malformed_response');
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(string $key, array $payload): ?Response
    {
        try {
            return Http::withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => (string) config('services.anthropic.version'),
            ])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('gias.assistant.request_timeout', 30))
                ->post(self::ENDPOINT, $payload);
        } catch (ConnectionException) {
            return null;
        } catch (Throwable $e) {
            $this->fail(class_basename($e));
        }
    }

    private function fail(string $reason): never
    {
        Log::warning('GIAS Assistant: Anthropic API call failed', ['reason' => $reason]);

        throw AssistantUnavailable::apiFailed($reason);
    }
}
