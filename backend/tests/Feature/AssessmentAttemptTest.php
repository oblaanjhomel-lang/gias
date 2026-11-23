<?php

namespace Tests\Feature;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Models\AssessmentAttempt;
use App\Models\Student;
use App\Models\User;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsAssessmentFixtures;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

class AssessmentAttemptTest extends TestCase
{
    use BuildsAssessmentFixtures;
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond(); // timers are checked to the second
        $this->setUpFixtures();
    }

    private function newStudent(string $name = 'Test Student'): Student
    {
        return $this->student($this->bsit, self::TAGUM, name: $name, ready: false);
    }

    /** Fails if is_correct appears anywhere in a student response. */
    private function assertNoCorrectAnswers(TestResponse $response): TestResponse
    {
        $walk = function (mixed $data, string $path) use (&$walk): void {
            if (! is_array($data)) {
                return;
            }
            $this->assertArrayNotHasKey('is_correct', $data, "is_correct leaked at {$path}");
            foreach ($data as $key => $value) {
                $walk($value, "{$path}.{$key}");
            }
        };
        $walk($response->json(), 'response');

        return $response;
    }

    private function startAs(Student $student, string $kind, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($student->user, 'web')->postJson("/api/student/assessments/{$kind}/start", $body);
    }

    public function test_starting_needs_a_published_test_one_attempt_and_consent_for_personality(): void
    {
        $student = $this->newStudent();
        $this->startAs($student, 'skills')->assertNotFound()->assertJsonPath('message', 'Your program’s skills assessment is not available yet.');

        $this->skillsTest($this->bsit, ['web' => 3]);
        $this->personalityTest($this->bsit);

        $this->assertNoCorrectAnswers($this->startAs($student, 'skills')->assertCreated()->assertJsonCount(3, 'data.items'));
        $this->startAs($student, 'skills')->assertStatus(409);

        $this->startAs($student, 'personality')->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->startAs($student, 'personality', ['consent' => false])->assertUnprocessable();
        $this->startAs($student, 'personality', ['consent' => true])->assertCreated()->assertJsonCount(20, 'data.items');
        $this->assertNotNull(AssessmentAttempt::where('kind', 'personality')->sole()->consent_at);

        $overview = $this->assertNoCorrectAnswers($this->getJson('/api/student/assessments')->assertOk())->json('data');
        $this->assertSame('in_progress', $overview['skills']['attempt']['status']);
        $this->assertTrue($overview['personality']['available']);
    }

    public function test_the_shuffled_order_is_stored_and_stable_and_answers_are_checked(): void
    {
        $test = $this->skillsTest($this->bsit, ['web' => 6, 'data' => 6]);
        $student = $this->newStudent();
        $first = $this->startAs($student, 'skills')->json('data');
        $attemptId = $first['attempt']['id'];

        $again = $this->getJson("/api/student/attempts/{$attemptId}")->assertOk()->json('data');
        $this->assertSame(array_column($first['items'], 'id'), array_column($again['items'], 'id'));
        $this->assertSame(array_column($first['items'][0]['options'], 'id'), array_column($again['items'][0]['options'], 'id'));
        $this->assertEqualsCanonicalizing($test->items()->pluck('id')->all(), array_column($first['items'], 'id'));

        $items = $test->items()->get();
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $items[0]->id, 'option_id' => $this->wrongOptionId($items[0])])
            ->assertOk()->assertJsonPath('data.answered', 1);
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $items[0]->id, 'option_id' => $this->correctOptionId($items[0])])
            ->assertOk()->assertJsonPath('data.answered', 1); // upsert, not a second row
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $items[0]->id, 'option_id' => $this->correctOptionId($items[1])])
            ->assertUnprocessable()->assertJsonValidationErrors('option_id');
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => 999999, 'option_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('item_id');

        $resumed = $this->getJson("/api/student/attempts/{$attemptId}")->json('data.items');
        $this->assertSame($this->correctOptionId($items[0]), collect($resumed)->firstWhere('id', $items[0]->id)['answer']['option_id']);

        // Someone else's attempt → 403.
        $other = $this->newStudent('Other Student');
        $this->app['auth']->forgetGuards();
        $this->actingAs($other->user, 'web');
        $this->getJson("/api/student/attempts/{$attemptId}")->assertForbidden();
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $items[0]->id, 'option_id' => $this->correctOptionId($items[0])])->assertForbidden();
        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertForbidden();
    }

    public function test_skills_scoring_hits_the_band_edges_and_replaces_the_students_skill_levels(): void
    {
        // 5 questions per skill → 0/20/40/60/80/100 %. Bands 40 / 60 / 80 (defaults).
        $test = $this->skillsTest($this->bsit, ['web' => 5, 'data' => 5, 'gis' => 5, 'networking' => 5, 'frontend' => 5]);
        $correctPerSkill = ['web' => 5, 'data' => 4, 'gis' => 3, 'networking' => 2, 'frontend' => 1];
        $student = $this->newStudent();
        $attemptId = $this->startAs($student, 'skills')->json('data.attempt.id');

        foreach ($correctPerSkill as $code => $right) {
            $items = $test->items()->where('skill_id', $this->skill($code)->id)->get();
            foreach ($items as $i => $item) {
                if ($code === 'frontend' && $i === 4) {
                    continue; // unanswered counts as wrong
                }
                $option = $i < $right ? $this->correctOptionId($item) : $this->wrongOptionId($item);
                $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'option_id' => $option])->assertOk();
            }
        }

        $this->assertNoCorrectAnswers($this->postJson("/api/student/attempts/{$attemptId}/submit")->assertOk());

        $attempt = AssessmentAttempt::find($attemptId);
        $this->assertSame(AttemptStatus::Submitted, $attempt->status);
        $this->assertFalse($attempt->auto_submitted);
        $this->assertSame(60.0, $attempt->score_percent); // 15 of 25
        $levels = collect($attempt->results)->mapWithKeys(fn (array $r) => [$r['name'] => [$r['percent'], $r['level']]])->all();
        $this->assertEquals([100, 3], $levels[self::SKILL_CODES['web']]);
        $this->assertEquals([80, 3], $levels[self::SKILL_CODES['data']]);        // exactly advanced_min
        $this->assertEquals([60, 2], $levels[self::SKILL_CODES['gis']]);         // exactly intermediate_min
        $this->assertEquals([40, 1], $levels[self::SKILL_CODES['networking']]);  // exactly beginner_min
        $this->assertEquals([20, 0], $levels[self::SKILL_CODES['frontend']]);

        // student_skill: levels ≥ 1 only, each carrying the attempt id.
        $rows = $student->skills()->get()->mapWithKeys(fn ($s) => [$s->name => [(int) $s->pivot->level, (int) $s->pivot->assessment_attempt_id]])->all();
        ksort($rows);
        $this->assertSame([
            self::SKILL_CODES['data'] => [3, $attemptId],
            self::SKILL_CODES['gis'] => [2, $attemptId],
            self::SKILL_CODES['networking'] => [1, $attemptId],
            self::SKILL_CODES['web'] => [3, $attemptId],
        ], $rows);

        // The student sees levels and the overall %, never answers or per-item marks.
        $results = $this->assertNoCorrectAnswers($this->getJson('/api/student/assessment-results')->assertOk())->json('data.skills');
        $this->assertSame(60, $results['score_percent']);
        $this->assertSame(['skill_id', 'name', 'percent', 'level', 'level_label'], array_keys($results['results'][0]));
        $this->getJson('/api/student/skills')->assertOk()->assertJsonCount(4, 'data');

        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertStatus(409);
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $test->items()->first()->id, 'option_id' => 1])->assertStatus(409);
    }

    public function test_coordinator_adjusted_bands_move_the_edges(): void
    {
        $test = $this->skillsTest($this->bsit, ['web' => 5]);
        $test->update(['beginner_min' => 41, 'intermediate_min' => 61, 'advanced_min' => 81]);
        $student = $this->newStudent();
        $attemptId = $this->startAs($student, 'skills')->json('data.attempt.id');

        foreach ($test->items()->get()->take(4) as $i => $item) { // 4/5 = 80 %
            $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'option_id' => $this->correctOptionId($item)]);
        }
        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertOk();

        $this->assertSame(2, AssessmentAttempt::find($attemptId)->results[0]['level']); // 80 < 81 → intermediate
    }

    public function test_personality_scoring_reverses_keyed_items_and_bands_each_trait(): void
    {
        $test = $this->personalityTest($this->bsit);
        $student = $this->newStudent();
        $attemptId = $this->startAs($student, 'personality', ['consent' => true])->json('data.attempt.id');

        $answer = function (string $prompt, int $likert) use ($test, $attemptId) {
            $item = $test->items()->where('prompt', $prompt)->sole();
            $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'likert' => $likert])->assertOk();
        };
        // Extraversion: 5, (rev) 1 → 5, 4, (rev) 2 → 4  ⇒ mean 4.5 → 87.5 % high
        $answer('Am the life of the party.', 5);
        $answer('Don’t talk a lot.', 1);
        $answer('Talk to a lot of different people at parties.', 4);
        $answer('Keep in the background.', 2);
        // Agreeableness: all 3 (reverse of 3 is 3) ⇒ 50 % average
        foreach (['Sympathize with others’ feelings.', 'Am not interested in other people’s problems.', 'Feel others’ emotions.', 'Am not really interested in others.'] as $p) {
            $answer($p, 3);
        }
        // Conscientiousness: + items 1, reverse items 5 → 1 ⇒ mean 1 → 0 % low
        $answer('Get chores done right away.', 1);
        $answer('Like order.', 1);
        $answer('Often forget to put things back in their proper place.', 5);
        $answer('Make a mess of things.', 5);
        // Emotional stability: only one answered (unanswered are excluded): 4 ⇒ 75 % high
        $answer('Am relaxed most of the time.', 4);
        // Openness: none answered ⇒ no score

        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $test->items()->first()->id, 'likert' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('likert');
        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertOk();

        $traits = collect(AssessmentAttempt::find($attemptId)->results)->keyBy('trait');
        $this->assertEquals(['mean' => 4.5, 'percent' => 87.5, 'band' => 'high'], $traits['extraversion'] ? collect($traits['extraversion'])->only(['mean', 'percent', 'band'])->all() : []);
        $this->assertEquals([3, 50, 'average'], [$traits['agreeableness']['mean'], $traits['agreeableness']['percent'], $traits['agreeableness']['band']]);
        $this->assertEquals([1, 0, 'low'], [$traits['conscientiousness']['mean'], $traits['conscientiousness']['percent'], $traits['conscientiousness']['band']]);
        $this->assertEquals([4, 75, 'high', 1], [$traits['emotional_stability']['mean'], $traits['emotional_stability']['percent'], $traits['emotional_stability']['band'], $traits['emotional_stability']['answered']]);
        $this->assertNull($traits['openness']['percent']);
        $this->assertSame(0, $student->skills()->count()); // personality never writes skill levels

        $this->assertNoCorrectAnswers($this->getJson('/api/student/assessment-results')->assertOk())
            ->assertJsonPath('data.personality.results.0.trait', 'openness');
    }

    public function test_an_expired_attempt_is_auto_submitted_on_the_next_request_or_by_the_command(): void
    {
        $test = $this->skillsTest($this->bsit, ['web' => 2], timeLimit: 10);
        $item = $test->items()->first();

        $late = $this->newStudent('Late Student');
        $attemptId = $this->startAs($late, 'skills')->assertJsonPath('data.attempt.remaining_seconds', 600)->json('data.attempt.id');
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'option_id' => $this->correctOptionId($item)])->assertOk();

        $this->travel(11)->minutes();
        $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'option_id' => $this->wrongOptionId($item)])
            ->assertStatus(409)->assertJsonPath('message', 'Time is up. Your test was submitted automatically with the answers you saved.');

        $attempt = AssessmentAttempt::find($attemptId);
        $this->assertSame(AttemptStatus::Submitted, $attempt->status);
        $this->assertTrue($attempt->auto_submitted);
        $this->assertSame(50.0, $attempt->score_percent); // the saved answer counted, the late one didn't
    }

    public function test_the_scheduled_command_closes_expired_attempts(): void
    {
        $this->skillsTest($this->bsit, ['web' => 2], timeLimit: 10);
        $student = $this->newStudent();
        $attemptId = $this->startAs($student, 'skills')->assertJsonPath('data.attempt.remaining_seconds', 600)->json('data.attempt.id');

        $this->travel(5)->minutes();
        $this->artisan('gias:close-expired-attempts')->expectsOutputToContain('Closed 0')->assertSuccessful();
        $this->travel(6)->minutes();
        $this->artisan('gias:close-expired-attempts')->expectsOutputToContain('Closed 1')->assertSuccessful();

        $attempt = AssessmentAttempt::find($attemptId);
        $this->assertTrue($attempt->auto_submitted);
        $this->assertSame(AttemptStatus::Submitted, $attempt->status);
        $this->assertEquals(0, $attempt->score_percent);
    }

    public function test_a_reset_voids_the_attempt_and_lets_the_student_start_again_on_the_current_version(): void
    {
        $v1 = $this->skillsTest($this->bsit, ['web' => 2]);
        $student = $this->newStudent();
        $attemptId = $this->startAs($student, 'skills')->json('data.attempt.id');
        foreach ($v1->items as $item) {
            $this->putJson("/api/student/attempts/{$attemptId}/answers", ['item_id' => $item->id, 'option_id' => $this->correctOptionId($item)]);
        }
        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertOk();
        $this->assertSame(1, $student->skills()->count());

        // A coordinator of another program can't reset it.
        $this->app['auth']->forgetGuards();
        $otherCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
        $this->actingAs($otherCoordinator, 'web')->postJson("/api/assessment-attempts/{$attemptId}/reset", ['reason' => 'Not my student at all'])->assertForbidden();
        $this->getJson("/api/assessment-attempts/{$attemptId}")->assertForbidden();

        // The coordinator sees correct answers in the review.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web');
        $this->getJson("/api/assessment-attempts/{$attemptId}")->assertOk()
            ->assertJsonPath('data.items.0.is_correct', true)
            ->assertJsonPath('data.items.0.options.0.is_correct', true);
        $this->postJson("/api/assessment-attempts/{$attemptId}/reset", ['reason' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/assessment-attempts/{$attemptId}/reset", ['reason' => 'Power outage during the test'])
            ->assertOk()->assertJsonPath('data.status', 'voided')->assertJsonPath('data.voided.reason', 'Power outage during the test');
        $this->postJson("/api/assessment-attempts/{$attemptId}/reset", ['reason' => 'Power outage during the test'])->assertStatus(409);

        $this->assertSame(0, $student->skills()->count());
        $attempt = AssessmentAttempt::find($attemptId);
        $this->assertSame($this->coordinator->id, $attempt->voided_by);

        // Results list shows the voided attempt; a new version is published meanwhile.
        $this->getJson("/api/assessments/{$v1->id}/results")->assertOk()->assertJsonPath('data.0.status', 'voided');
        $v1->update(['status' => 'archived']);
        $v2 = $this->skillsTest($this->bsit, ['web' => 3]);

        $restart = $this->startAs($student, 'skills')->assertCreated()->json('data');
        $this->assertSame($v2->id, $restart['assessment']['id']);
        $this->assertCount(3, $restart['items']);
    }

    public function test_results_list_every_student_of_the_program(): void
    {
        $test = $this->skillsTest($this->bsit, ['web' => 2]);
        $started = $this->newStudent('Ana Started');
        $this->newStudent('Ben Not Started');
        $this->student($this->bsab, self::TAGUM, name: 'Other Program', ready: false);
        $this->startAs($started, 'skills');

        $this->app['auth']->forgetGuards();
        $rows = $this->actingAs($this->coordinator, 'web')->getJson("/api/assessments/{$test->id}/results")->assertOk()->json('data');
        $this->assertSame([['Ana Started', 'in_progress'], ['Ben Not Started', 'not_started']], array_map(fn (array $r) => [$r['student']['name'], $r['status']], $rows));
    }

    public function test_level_bands_at_the_exact_edges(): void
    {
        $levels = array_map(
            fn (float $p) => AttemptService::levelFor($p, 40, 60, 80),
            [39, 39.99, 40, 59, 59.99, 60, 79, 79.99, 80, 100],
        );
        $this->assertSame([0, 0, 1, 1, 1, 2, 2, 2, 3, 3], $levels);
        $this->assertSame(['low', 'average', 'average', 'average', 'high'], array_map(
            fn (float $p) => AttemptService::bandFor($p), [39.99, 40, 50, 60, 60.01],
        ));
    }
}
