<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantToolCall;
use App\Models\User;
use App\Services\AssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\Concerns\FakesAnthropic;
use Tests\TestCase;

/**
 * Module 11: GIAS Assistant request flow — per-role tools and guides, the tool loop, guards,
 * conversations, history, failures, token usage, pruning and the admin usage report.
 * The Anthropic API is always faked.
 */
class AssistantTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use FakesAnthropic;
    use RefreshDatabase;

    private const TOOLS = [
        'student' => ['get_my_profile', 'get_my_deployment', 'get_my_weekly_reports', 'get_my_assessments', 'get_my_evaluations'],
        'coordinator' => ['search_my_students', 'get_student_summary', 'get_program_summary', 'list_pending_student_approvals'],
        'partner' => ['list_my_interns', 'get_intern_hours', 'list_reports_awaiting_signature', 'get_my_slots_and_programs', 'get_my_hosting_history'],
        'admin' => ['search_students', 'get_student_summary', 'get_program_summary', 'list_pending_partner_approvals', 'get_partner_summary'],
        'dean' => ['search_students', 'get_student_summary', 'get_program_summary', 'list_pending_partner_approvals', 'get_partner_summary'],
    ];

    private const GUIDE_HEADINGS = [
        'student' => '# GIAS guide for Students',
        'coordinator' => '# GIAS guide for OJT Coordinators',
        'partner' => '# GIAS guide for Industry Partners',
        'admin' => '# GIAS guide for Admins',
        'dean' => '# GIAS guide for Institute Deans',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();
        $this->setUpAnthropic();
    }

    private function userFor(string $role): User
    {
        return match ($role) {
            'admin' => $this->admin,
            'dean' => User::factory()->role(UserRole::Dean)->create(),
            'coordinator' => $this->coordinator,
            'partner' => $this->partner('Host Co', self::TAGUM, 3)->user,
            'student' => $this->student($this->bsit, self::TAGUM, name: 'Ivy Intern')->user,
        };
    }

    private function send(User $user, string $message = 'Hello', ?int $conversationId = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->postJson('/api/assistant/messages', array_filter([
            'message' => $message, 'conversation_id' => $conversationId,
        ]));
    }

    // Per-role tools and guides

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return ['student' => ['student'], 'coordinator' => ['coordinator'], 'partner' => ['partner'], 'admin' => ['admin'], 'dean' => ['dean']];
    }

    #[DataProvider('roles')]
    public function test_each_role_gets_only_its_tools_and_its_guide(string $role): void
    {
        $this->fakeAnthropicText('Hi!');

        $this->send($this->userFor($role))->assertOk()->assertJsonPath('message.content', 'Hi!');

        $payload = $this->sentPayloads()[0];
        $this->assertSame(self::TOOLS[$role], array_column($payload['tools'], 'name'));
        foreach ($payload['tools'] as $tool) {
            $this->assertFalse($tool['input_schema']['additionalProperties']);
        }
        $this->assertStringContainsString(self::GUIDE_HEADINGS[$role], $payload['system']);
        foreach (self::GUIDE_HEADINGS as $other => $heading) {
            if ($other !== $role) {
                $this->assertStringNotContainsString($heading, $payload['system'], "{$role} prompt contains the {$other} guide");
            }
        }
        $this->assertStringContainsString('## Help guide', $payload['system']);
        $this->assertSame(['type' => 'ephemeral'], $payload['cache_control']);
        $this->assertSame('claude-haiku-5-5', $payload['model']);
        $this->assertSame(1024, $payload['max_tokens']);
        $this->assertSame(self::FAKE_KEY, $this->recordedRequest()->header('x-api-key')[0]);
        $this->assertNotEmpty($this->recordedRequest()->header('anthropic-version')[0]);

        $this->assertStringNotContainsStringIgnoringCase('personality', $payload['system']); // there is no personality test
    }

    // Tool loop

    public function test_the_tool_loop_runs_tools_and_saves_the_final_text(): void
    {
        $this->fakeAnthropic([
            $this->toolUseMessage([['get_program_summary', []], ['list_pending_student_approvals', []]]),
            $this->textMessage('BSIT has no pending approvals.'),
        ]);

        $response = $this->send($this->coordinator, 'Summarize my program')->assertOk()
            ->assertJsonPath('message.content', 'BSIT has no pending approvals.');

        $payloads = $this->sentPayloads();
        $this->assertCount(2, $payloads);
        $second = $payloads[1]['messages'];
        $this->assertSame('assistant', $second[1]['role']);
        $this->assertSame('tool_use', $second[1]['content'][1]['type']);
        $results = $this->lastToolResults();
        $this->assertCount(2, $results); // ONE user message with both results
        $this->assertSame($second[1]['content'][1]['id'], $results[0]['tool_use_id']);
        $this->assertSame($second[1]['content'][2]['id'], $results[1]['tool_use_id']);
        $this->assertArrayNotHasKey('is_error', $results[0]);
        $this->assertSame('BSIT', json_decode($results[0]['content'], true)['program']['code']);

        $reply = AssistantMessage::findOrFail($response->json('message.id'));
        $this->assertSame('end_turn', $reply->stop_reason);
        $this->assertSame(['get_program_summary', 'list_pending_student_approvals'], $reply->toolCalls()->orderBy('id')->pluck('tool_name')->all());
        $this->assertSame([AssistantToolCall::OK, AssistantToolCall::OK], $reply->toolCalls()->pluck('status')->all());
        // Only plain text turns are stored.
        $this->assertSame(['user', 'assistant'], AssistantMessage::orderBy('id')->pluck('role')->all());
    }

    /** Regression: a tool called with no arguments must go back as `"input":{}`, never `[]` (API 400). */
    public function test_tool_inputs_are_sent_back_as_json_objects(): void
    {
        $this->fakeAnthropic([
            $this->toolUseMessage([['get_program_summary', []], ['search_my_students', ['filter' => 'unplaced']]]),
            $this->textMessage('3 students are unplaced.'),
        ]);

        $this->send($this->coordinator, 'How many students are not deployed yet?')->assertOk()
            ->assertJsonPath('message.content', '3 students are unplaced.');

        $body = $this->recordedRequest(1)->body();
        $this->assertStringContainsString('"name":"get_program_summary","input":{}', $body);
        $this->assertStringContainsString('"name":"search_my_students","input":{"filter":"unplaced"}', $body);
        $this->assertStringNotContainsString('"input":[]', $body);
    }

    public function test_the_tool_loop_stops_at_max_tool_rounds(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->toolUseMessage([['get_program_summary', []]]), 200)]);

        $this->send($this->coordinator)->assertOk()->assertJsonPath('message.content', AssistantService::OVER_ROUNDS);

        $this->assertCount(1 + 4, $this->sentPayloads());
        $this->assertSame(4, AssistantToolCall::count());
        $this->assertSame('max_tool_rounds', AssistantMessage::where('role', 'assistant')->sole()->stop_reason);
    }

    // Guards

    public function test_a_message_must_be_1_to_1000_characters(): void
    {
        $this->fakeAnthropicText();

        $this->send($this->coordinator, str_repeat('a', 1001))->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->send($this->coordinator, '   ')->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->send($this->coordinator, str_repeat('a', 1000))->assertOk();
        $this->assertCount(1, $this->sentPayloads());
    }

    public function test_the_eleventh_message_in_a_minute_is_throttled(): void
    {
        $this->fakeAnthropicText();
        $student = $this->userFor('student');

        foreach (range(1, 10) as $i) {
            $this->send($student, "Question {$i}")->assertOk();
        }
        $this->send($student, 'Question 11')->assertStatus(429)
            ->assertJsonPath('message', 'Too many messages. Wait a minute and try again.');

        $this->send($this->coordinator)->assertOk(); // per user
        $this->travel(61)->seconds();
        $this->send($student, 'Question 12')->assertOk();
    }

    public function test_the_daily_cap(): void
    {
        config(['gias.assistant.daily_messages_per_user' => 3]);
        $this->fakeAnthropicText();

        foreach (range(1, 3) as $i) {
            $this->send($this->coordinator, "Q{$i}")->assertOk();
            $this->travel(1)->minutes();
        }
        $this->send($this->coordinator, 'Q4')->assertStatus(429)->assertJsonPath('message', 'You\'ve reached today\'s assistant limit.');

        $this->travelTo('2026-11-18 01:00:00'); // next day in Asia/Manila (app.timezone since Revision R5)
        $this->send($this->coordinator, 'Q5')->assertOk();
    }

    public function test_a_disabled_assistant_answers_503(): void
    {
        config(['gias.assistant.enabled' => false]);
        $this->fakeAnthropicText();

        $this->send($this->coordinator)->assertStatus(503);
        $this->assertSame([], $this->sentPayloads());
    }

    public function test_an_api_failure_is_a_friendly_503_without_secrets(): void
    {
        Sleep::fake();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'internal detail XYZ-123']], 500)]);

        $response = $this->send($this->coordinator, 'Hello?')->assertStatus(503);

        $conversation = AssistantConversation::sole();
        $response->assertExactJson([
            'message' => 'The assistant is unavailable right now. Please try again later.',
            'conversation_id' => $conversation->id, // a retry continues this chat
        ]);
        $this->assertStringNotContainsString(self::FAKE_KEY, $response->getContent());
        $this->assertStringNotContainsString('XYZ-123', $response->getContent());
        $this->assertSame(['user'], AssistantMessage::pluck('role')->all()); // the question is kept
        Sleep::assertNeverSlept(); // 500 is not retried
    }

    public function test_a_retry_after_a_failure_continues_the_same_conversation(): void
    {
        Sleep::fake();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['error' => ['type' => 'api_error']], 500)
            ->push($this->textMessage('Hi again.'), 200)]);

        $conversationId = $this->send($this->coordinator, 'Hello?')->assertStatus(503)->json('conversation_id');
        $this->send($this->coordinator, 'Hello?', $conversationId)->assertOk()
            ->assertJsonPath('conversation_id', $conversationId);

        $this->assertSame(1, AssistantConversation::count());
        $this->assertSame(['user', 'user', 'assistant'], AssistantMessage::orderBy('id')->pluck('role')->all());
    }

    public function test_requests_go_to_the_configured_base_url(): void
    {
        config(['services.anthropic.base_url' => 'http://127.0.0.1:8002/']);
        Http::fake(['127.0.0.1:8002/*' => Http::response($this->textMessage('From the stub.'), 200)]);

        $this->send($this->coordinator)->assertOk()->assertJsonPath('message.content', 'From the stub.');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8002/v1/messages');
    }

    public function test_429_and_529_are_retried_once(): void
    {
        Sleep::fake();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['error' => ['type' => 'overloaded_error']], 529)
            ->push($this->textMessage('Back again.'), 200)]);

        $this->send($this->coordinator)->assertOk()->assertJsonPath('message.content', 'Back again.');
        Sleep::assertSleptTimes(1);

        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'rate_limit_error']], 429)]);
        $this->send($this->coordinator)->assertStatus(503);
    }

    public function test_a_missing_api_key_is_a_503(): void
    {
        config(['services.anthropic.key' => null]);
        $this->fakeAnthropicText();

        $this->send($this->coordinator)->assertStatus(503);
    }

    // Conversations and history

    public function test_only_the_owner_can_read_continue_or_delete_a_conversation(): void
    {
        $this->fakeAnthropicText('Answer');
        $id = $this->send($this->coordinator, 'First question')->assertOk()->json('conversation_id');
        $this->send($this->coordinator, 'Second question', $id)->assertOk()->assertJsonPath('conversation_id', $id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->getJson('/api/assistant/conversations')
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.title', 'First question');
        $this->getJson("/api/assistant/conversations/{$id}")->assertOk()
            ->assertJsonPath('data.messages.*.content', ['First question', 'Answer', 'Second question', 'Answer']);

        $other = $this->admin;
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web')->getJson("/api/assistant/conversations/{$id}")->assertNotFound();
        $this->deleteJson("/api/assistant/conversations/{$id}")->assertNotFound();
        $this->send($other, 'Hijack', $id)->assertNotFound();
        $this->getJson('/api/assistant/conversations')->assertOk()->assertJsonCount(0, 'data'); // rejected before anything is saved
        $this->assertSame(1, AssistantConversation::count());
        $this->assertSame(4, AssistantMessage::count());

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->deleteJson("/api/assistant/conversations/{$id}")->assertNoContent();
        $this->assertSame(0, AssistantMessage::count());
    }

    public function test_history_is_limited_to_the_last_text_turns(): void
    {
        $conversation = AssistantConversation::create(['user_id' => $this->coordinator->id, 'title' => 'Old']);
        foreach (range(1, 30) as $i) {
            $conversation->messages()->create(['role' => $i % 2 ? 'user' : 'assistant', 'content' => "Turn {$i}"]);
        }
        $this->fakeAnthropicText();

        $this->send($this->coordinator, 'New question', $conversation->id)->assertOk();

        $messages = $this->sentPayloads()[0]['messages'];
        $this->assertCount(10 + 1, $messages);
        $this->assertSame('Turn 21', $messages[0]['content']);
        $this->assertSame('user', $messages[0]['role']);
        $this->assertSame('Turn 30', $messages[9]['content']);
        $this->assertSame(['role' => 'user', 'content' => 'New question'], $messages[10]);
    }

    // Usage, pruning, admin report

    public function test_usage_and_cache_tokens_are_saved(): void
    {
        $this->fakeAnthropic([
            $this->toolUseMessage([['get_program_summary', []]], ['input_tokens' => 120, 'output_tokens' => 30, 'cache_creation_input_tokens' => 2000, 'cache_read_input_tokens' => 0]),
            $this->textMessage('Done.', ['input_tokens' => 80, 'output_tokens' => 40, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2000]),
        ]);

        $this->send($this->coordinator)->assertOk();

        $reply = AssistantMessage::where('role', 'assistant')->sole();
        $this->assertSame([200, 70, 2000, 2000], [$reply->input_tokens, $reply->output_tokens, $reply->cache_creation_tokens, $reply->cache_read_tokens]);
        $this->assertSame('claude-haiku-5-5', $reply->model);
    }

    public function test_the_prune_command_deletes_old_conversations(): void
    {
        $old = AssistantConversation::create(['user_id' => $this->coordinator->id, 'title' => 'Old']);
        $old->messages()->create(['role' => 'user', 'content' => 'Old question']);
        $old->forceFill(['updated_at' => now()->subDays(91)])->saveQuietly();
        $recent = AssistantConversation::create(['user_id' => $this->coordinator->id, 'title' => 'Recent']);
        $recent->forceFill(['updated_at' => now()->subDays(89)])->saveQuietly();

        $this->artisan('gias:prune-assistant')->expectsOutputToContain('Deleted 1')->assertSuccessful();

        $this->assertSame([$recent->id], AssistantConversation::pluck('id')->all());
        $this->assertSame(0, AssistantMessage::count());
    }

    public function test_the_admin_usage_report_has_numbers_but_no_content(): void
    {
        $this->fakeAnthropic([
            $this->toolUseMessage([['get_partner_summary', []]], ['input_tokens' => 100, 'output_tokens' => 10, 'cache_read_input_tokens' => 50]),
            $this->textMessage('SECRET-ANSWER-TEXT', ['input_tokens' => 100, 'output_tokens' => 10, 'cache_read_input_tokens' => 50]),
        ]);
        $this->send($this->coordinator, 'SECRET-QUESTION-TEXT')->assertOk(); // the coordinator has no get_partner_summary → denied

        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($this->admin, 'web')->getJson('/api/admin/assistant/usage')
            ->assertOk()
            ->assertJsonPath('data.by_role.0', [
                'role' => 'coordinator', 'messages' => 1, 'input_tokens' => 200, 'output_tokens' => 20,
                'cache_creation_tokens' => 0, 'cache_read_tokens' => 100, 'denied_tool_calls' => 1,
            ])
            ->assertJsonPath('data.days.0.date', '2026-11-17');
        $this->assertStringNotContainsString('SECRET-', $response->getContent());

        $this->getJson('/api/admin/assistant/usage?from=2026-11-18&to=2026-11-01')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->getJson('/api/admin/assistant/usage')->assertForbidden();
    }

    public function test_guests_cannot_use_the_assistant(): void
    {
        $this->postJson('/api/assistant/messages', ['message' => 'Hi'])->assertUnauthorized();
        $this->getJson('/api/assistant/conversations')->assertUnauthorized();
        $this->assertSame(UserRole::Admin, $this->admin->role);
    }
}
