<?php

namespace Tests\Feature;

use App\Enums\AssessmentStatus;
use App\Events\AssessmentPublished;
use App\Models\Assessment;
use App\Models\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsAssessmentFixtures;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

class AssessmentBuilderTest extends TestCase
{
    use BuildsAssessmentFixtures;
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
        // Keep the fixture skills small: only web + data stay active.
        Skill::where('program_id', $this->bsit->id)->whereNotIn('name', [self::SKILL_CODES['web'], self::SKILL_CODES['data']])->update(['is_active' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function question(string $code, int $correct = 0, int $options = 4): array
    {
        return [
            'prompt' => "A {$code} question",
            'skill_id' => $this->skill($code)->id,
            'options' => array_map(fn (int $i) => ['label' => "Option {$i}", 'is_correct' => $i === $correct], range(0, $options - 1)),
        ];
    }

    public function test_a_personality_draft_is_prefilled_from_the_template(): void
    {
        $this->actingAs($this->coordinator, 'web');

        $data = $this->postJson('/api/assessments', ['kind' => 'personality'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.locked', false)
            ->json('data');

        $this->assertCount(20, $data['items']);
        $perTrait = collect($data['items'])->countBy('trait')->all();
        ksort($perTrait);
        $this->assertSame(['agreeableness' => 4, 'conscientiousness' => 4, 'emotional_stability' => 4, 'extraversion' => 4, 'openness' => 4], $perTrait);
        $this->assertSame('Am the life of the party.', $data['items'][0]['prompt']);
        $this->assertTrue(collect($data['items'])->firstWhere('prompt', 'Have frequent mood swings.')['reverse_keyed']);

        // A second draft while one is open → 409.
        $this->postJson('/api/assessments', ['kind' => 'personality'])->assertStatus(409);

        $this->postJson('/api/assessments', ['kind' => 'skills'])->assertCreated()->assertJsonCount(0, 'data.items');
    }

    public function test_the_publish_checklist_lists_every_failure(): void
    {
        $this->actingAs($this->coordinator, 'web');
        $id = $this->postJson('/api/assessments', ['kind' => 'skills'])->json('data.id');

        // One web question only: too few questions, data has none, web has only 1.
        $this->postJson("/api/assessments/{$id}/items", $this->question('web'))->assertOk();

        $checks = collect($this->getJson("/api/assessments/{$id}/publish-check")->assertOk()->assertJsonPath('data.ok', false)->json('data.checks'))->keyBy('key');
        $this->assertFalse($checks['min_items']['passed']);
        $this->assertSame('the test has 1', $checks['min_items']['detail']);
        $this->assertTrue($checks['options']['passed']);
        $this->assertTrue($checks['item_skills']['passed']);
        $this->assertFalse($checks['skill_coverage']['passed']);
        $this->assertSame('add questions for Data analysis, Web development (PHP/Laravel)', $checks['skill_coverage']['detail']);

        $this->postJson("/api/assessments/{$id}/publish")->assertUnprocessable()->assertJsonValidationErrors('checks');

        // A skill deactivated after it got questions also fails the check.
        foreach (range(1, 5) as $n) {
            $this->postJson("/api/assessments/{$id}/items", $this->question('web'));
            $this->postJson("/api/assessments/{$id}/items", $this->question('data'));
        }
        $this->assertTrue($this->getJson("/api/assessments/{$id}/publish-check")->json('data.ok'));
        $this->skill('data')->update(['is_active' => false]);
        $checks = collect($this->getJson("/api/assessments/{$id}/publish-check")->json('data.checks'))->keyBy('key');
        $this->assertFalse($checks['item_skills']['passed']);
    }

    public function test_question_validation(): void
    {
        $this->actingAs($this->coordinator, 'web');
        $id = $this->postJson('/api/assessments', ['kind' => 'skills'])->json('data.id');

        $twoCorrect = $this->question('web');
        $twoCorrect['options'][1]['is_correct'] = true;
        $this->postJson("/api/assessments/{$id}/items", $twoCorrect)->assertUnprocessable()->assertJsonValidationErrors(['options' => 'exactly one']);
        $this->postJson("/api/assessments/{$id}/items", $this->question('web', options: 1))->assertUnprocessable()->assertJsonValidationErrors('options');
        $this->postJson("/api/assessments/{$id}/items", $this->question('web', options: 7))->assertUnprocessable()->assertJsonValidationErrors('options');

        $otherProgram = Skill::create(['program_id' => $this->bsab->id, 'name' => 'Crop production']);
        $this->postJson("/api/assessments/{$id}/items", ['skill_id' => $otherProgram->id] + $this->question('web'))
            ->assertUnprocessable()->assertJsonValidationErrors('skill_id');

        $personality = $this->postJson('/api/assessments', ['kind' => 'personality'])->json('data.id');
        $this->postJson("/api/assessments/{$personality}/items", ['prompt' => 'Am bold.', 'trait' => 'neuroticism'])
            ->assertUnprocessable()->assertJsonValidationErrors('trait');
        $this->putJson("/api/assessments/{$id}", ['beginner_min' => 60, 'intermediate_min' => 60])
            ->assertUnprocessable()->assertJsonValidationErrors('intermediate_min');
        $this->putJson("/api/assessments/{$id}", ['time_limit_minutes' => 4])->assertUnprocessable()->assertJsonValidationErrors('time_limit_minutes');
        $this->putJson("/api/assessments/{$id}", ['time_limit_minutes' => 30, 'beginner_min' => 50])->assertOk()
            ->assertJsonPath('data.time_limit_minutes', 30)->assertJsonPath('data.beginner_min', 50);
    }

    public function test_publishing_locks_the_version_archives_the_old_one_and_new_versions_clone(): void
    {
        Event::fake([AssessmentPublished::class]);
        $this->actingAs($this->coordinator, 'web');
        $v1 = $this->skillsTest($this->bsit, ['web' => 5, 'data' => 5], status: AssessmentStatus::Draft);

        $this->postJson("/api/assessments/{$v1->id}/publish")->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.locked', true);
        Event::assertDispatched(AssessmentPublished::class);

        // Locked: every write is a 409.
        $item = $v1->items()->first();
        $this->postJson("/api/assessments/{$v1->id}/items", $this->question('web'))->assertStatus(409);
        $this->putJson("/api/assessment-items/{$item->id}", $this->question('web'))->assertStatus(409);
        $this->deleteJson("/api/assessment-items/{$item->id}")->assertStatus(409);
        $this->putJson("/api/assessments/{$v1->id}", ['title' => 'New'])->assertStatus(409);
        $this->postJson("/api/assessments/{$v1->id}/reorder", ['item_ids' => $v1->items()->pluck('id')->reverse()->values()])->assertStatus(409);

        // A new version clones the items and options into a draft.
        $v2 = $this->postJson("/api/assessments/{$v1->id}/new-version")->assertCreated()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft')->json('data');
        $this->assertCount(10, $v2['items']);
        $this->assertSame($v1->items()->pluck('prompt')->all(), array_column($v2['items'], 'prompt'));
        $this->assertSame(1, collect($v2['items'][0]['options'])->where('is_correct', true)->count());
        $this->postJson("/api/assessments/{$v1->id}/new-version")->assertStatus(409); // one draft at a time

        // Edit the draft (reorder), then publish: v1 archived, only one published.
        $ids = array_reverse(array_column($v2['items'], 'id'));
        $this->postJson("/api/assessments/{$v2['id']}/reorder", ['item_ids' => $ids])->assertOk()->assertJsonPath('data.items.0.id', $ids[0]);
        $this->postJson("/api/assessments/{$v2['id']}/reorder", ['item_ids' => array_slice($ids, 1)])->assertUnprocessable();
        $this->postJson("/api/assessments/{$v2['id']}/publish")->assertOk();

        $this->assertSame(AssessmentStatus::Archived, $v1->fresh()->status);
        $this->assertSame(1, Assessment::where('program_id', $this->bsit->id)->where('kind', 'skills')->where('status', 'published')->count());
        $this->getJson('/api/assessments?kind=skills')->assertOk()->assertJsonPath('data.0.version', 2)->assertJsonPath('data.1.status', 'archived');

        // POST /assessments with a published version → a clone too.
        $this->postJson('/api/assessments', ['kind' => 'skills'])->assertCreated()->assertJsonPath('data.version', 3)->assertJsonCount(10, 'data.items');
    }

    public function test_coordinators_cannot_build_another_programs_tests(): void
    {
        $other = $this->skillsTest($this->bsab, [], status: AssessmentStatus::Draft);
        $this->actingAs($this->coordinator, 'web');

        $this->getJson("/api/assessments/{$other->id}")->assertForbidden();
        $this->putJson("/api/assessments/{$other->id}", ['title' => 'Mine'])->assertForbidden();
        $this->postJson("/api/assessments/{$other->id}/publish")->assertForbidden();
        $this->postJson('/api/assessments', ['kind' => 'skills', 'program_id' => $this->bsab->id])->assertForbidden();
        $this->getJson("/api/programs/{$this->bsab->id}/assessment-status")->assertForbidden();
        $this->getJson("/api/programs/{$this->bsit->id}/assessment-status")->assertOk()
            ->assertJsonPath('data', ['program_id' => $this->bsit->id, 'skills_published' => false, 'personality_published' => false, 'students_not_ready' => 0]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'web')->getJson("/api/assessments/{$other->id}")->assertOk();
        $this->postJson('/api/assessments', ['kind' => 'skills'])->assertUnprocessable()->assertJsonValidationErrors('program_id');
    }
}
