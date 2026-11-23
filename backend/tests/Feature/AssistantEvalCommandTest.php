<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Module 11 eval kit: the command reads the role's 25 questions and asks before spending API
 * credit. Declining sends nothing. (The kit itself is never run in the automated suite.)
 */
class AssistantEvalCommandTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    public function test_it_reads_the_roles_questions_and_sends_nothing_when_declined(): void
    {
        $this->setUpFixtures();
        Http::preventStrayRequests();

        foreach (['coordinator' => $this->coordinator, 'admin' => $this->admin] as $role => $user) {
            $this->artisan('gias:assistant-eval', ['--role' => $role, '--user' => $user->email])
                ->expectsConfirmation('This sends 25 questions to the real Anthropic API ('.config('services.anthropic.model').") as {$user->email} and spends API credit. Continue?", 'no')
                ->expectsOutput('Cancelled. Nothing was sent.')
                ->assertSuccessful();
        }

        $this->artisan('gias:assistant-eval', ['--role' => 'student', '--user' => $this->coordinator->email])->assertFailed();
        $this->artisan('gias:assistant-eval', ['--role' => 'janitor', '--user' => $this->coordinator->email])->assertFailed();
        Http::assertNothingSent();
    }
}
