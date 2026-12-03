<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsAssessmentFixtures;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Revision R4: GIAS has no personality questionnaire. No API response, for any role, carries a
 * `personality`, `traits` or `preferred_traits` key, and the trait endpoints are gone.
 */
class NoPersonalityDataTest extends TestCase
{
    use BuildsAssessmentFixtures;
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private const FORBIDDEN = ['personality', 'traits', 'preferred_traits'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();
    }

    private function fetchAs(User $user, string $url): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->getJson($url)->assertSuccessful();
    }

    /** Fails if a forbidden key appears anywhere in the JSON. */
    private function assertNoPersonalityKeys(TestResponse $response, string $url): void
    {
        $walk = function (mixed $data, string $path) use (&$walk, $url): void {
            if (! is_array($data)) {
                return;
            }
            foreach ($data as $key => $value) {
                if (is_string($key)) {
                    $this->assertNotContains($key, self::FORBIDDEN, "{$url}: forbidden key at {$path}.{$key}");
                }
                $walk($value, "{$path}.{$key}");
            }
        };
        $walk($response->json(), 'response');
    }

    public function test_no_response_contains_personality_or_trait_keys(): void
    {
        $test = $this->skillsTest($this->bsit, ['web' => 2]);
        $partner = $this->partner('Host Co', self::TAGUM, 3, ['web' => 2]);
        $ready = $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Ready Student');
        $this->deploy($this->student($this->bsit, self::TAGUM, ['web' => 2], name: 'Placed Intern'), $partner);
        $taker = $this->student($this->bsit, self::TAGUM, name: 'Test Taker', ready: false);

        $this->actingAs($taker->user, 'web');
        $attemptId = $this->postJson('/api/student/assessment/start')->assertCreated()->json('data.attempt.id');
        $this->assertNoPersonalityKeys($this->fetchAs($taker->user, "/api/student/attempts/{$attemptId}"), 'attempt');

        $urls = [
            [$this->coordinator, '/api/dashboard'],
            [$this->coordinator, '/api/recommendations/students'],
            [$this->coordinator, "/api/recommendations/students/{$ready->user_id}"],
            [$this->coordinator, '/api/program-skills'],
            [$this->coordinator, '/api/assessments'],
            [$this->coordinator, "/api/assessments/{$test->id}"],
            [$this->coordinator, "/api/assessments/{$test->id}/results"],
            [$this->coordinator, "/api/assessments/{$test->id}/publish-check"],
            [$this->coordinator, "/api/programs/{$this->bsit->id}/assessment-status"],
            [$this->coordinator, "/api/assessment-attempts/{$attemptId}"],
            [$this->admin, '/api/dashboard'],
            [$this->admin, "/api/recommendations/students/{$ready->user_id}"],
            [$partner->user, '/api/dashboard'],
            [$partner->user, '/api/partner/programs'],
            [$partner->user, "/api/partner/skills?program_id={$this->bsit->id}"],
            [$partner->user, '/api/partner/matching-summary'],
            [$partner->user, '/api/partner/interns'],
            [$ready->user, '/api/dashboard'],
            [$ready->user, '/api/student/assessment'],
            [$ready->user, '/api/student/assessment-results'],
            [$ready->user, '/api/student/skills'],
            [$ready->user, '/api/student/recommendations'],
        ];
        foreach ($urls as [$user, $url]) {
            $this->assertNoPersonalityKeys($this->fetchAs($user, $url), $url);
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web');
        $this->assertNoPersonalityKeys(
            $this->postJson('/api/recommendations/draft', ['algorithm' => 'wsm'])->assertOk(),
            'draft',
        );
    }

    public function test_the_personality_and_trait_endpoints_are_gone(): void
    {
        $partner = $this->partner('Host Co', self::TAGUM, 3);
        $student = $this->student($this->bsit, self::TAGUM, ready: false);

        $this->actingAs($partner->user, 'web');
        $this->getJson('/api/partner/trait-preferences')->assertNotFound();
        $this->putJson('/api/partner/trait-preferences', ['traits' => ['openness']])->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->actingAs($student->user, 'web');
        $this->postJson('/api/student/assessments/personality/start', ['consent' => true])->assertNotFound();
        $this->postJson('/api/student/assessments/skills/start')->assertNotFound(); // no {kind} segment any more
    }
}
