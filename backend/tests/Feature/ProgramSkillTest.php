<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAssessmentFixtures;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

class ProgramSkillTest extends TestCase
{
    use BuildsAssessmentFixtures;
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
    }

    public function test_a_coordinator_manages_only_their_own_programs_skills(): void
    {
        Skill::create(['program_id' => $this->bsab->id, 'name' => 'Crop production']);
        $this->actingAs($this->coordinator, 'web');

        $this->getJson('/api/program-skills')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonStructure(['data' => [['id', 'program_id', 'name', 'is_active', 'items_count', 'partners_count', 'students_count']]]);
        $this->getJson("/api/program-skills?program_id={$this->bsab->id}")->assertForbidden();

        $id = $this->postJson('/api/program-skills', ['name' => 'Cloud basics'])
            ->assertCreated()
            ->assertJsonPath('data.program_id', $this->bsit->id)
            ->json('data.id');
        $this->postJson('/api/program-skills', ['name' => 'Cloud basics'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $bsabSkill = Skill::where('program_id', $this->bsab->id)->sole();
        $this->putJson("/api/program-skills/{$bsabSkill->id}", ['name' => 'Mine now'])->assertForbidden();
        $this->deleteJson("/api/program-skills/{$bsabSkill->id}")->assertForbidden();

        $this->putJson("/api/program-skills/{$id}", ['name' => 'Cloud fundamentals'])->assertOk()->assertJsonPath('data.name', 'Cloud fundamentals');

        // The same name may exist in another program.
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]), 'web')
            ->postJson('/api/program-skills', ['name' => 'Cloud fundamentals'])->assertCreated();
    }

    public function test_an_admin_must_name_the_program(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->getJson('/api/program-skills')->assertUnprocessable()->assertJsonValidationErrors('program_id');
        $this->postJson('/api/program-skills', ['name' => 'Farm records'])->assertUnprocessable()->assertJsonValidationErrors('program_id');
        $this->postJson('/api/program-skills', ['name' => 'Farm records', 'program_id' => $this->bsab->id])
            ->assertCreated()->assertJsonPath('data.program_id', $this->bsab->id);
        $this->getJson("/api/program-skills?program_id={$this->bsab->id}")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_only_unused_skills_can_be_deleted_used_ones_are_deactivated(): void
    {
        $this->actingAs($this->coordinator, 'web');
        $unused = $this->skill('ui');
        $this->deleteJson("/api/program-skills/{$unused->id}")->assertNoContent();
        $this->assertModelMissing($unused);

        // Used by a test item, a partner need, or a student level → 422.
        $this->skillsTest($this->bsit, ['web' => 1]);
        $this->partner('Needs Data', self::TAGUM, 2, ['data' => 2]);
        $this->student($this->bsit, self::TAGUM, ['gis' => 2]);

        foreach (['web', 'data', 'gis'] as $code) {
            $this->deleteJson("/api/program-skills/{$this->skill($code)->id}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['skill' => 'Deactivate it instead']);
        }

        $this->putJson("/api/program-skills/{$this->skill('web')->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.items_count', 1);
    }

    public function test_students_and_partners_cannot_manage_program_skills(): void
    {
        $this->actingAs($this->student($this->bsit, self::TAGUM)->user, 'web')->getJson('/api/program-skills')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->partner('Co', self::TAGUM, 1)->user, 'web')->postJson('/api/program-skills', ['name' => 'X'])->assertForbidden();
    }
}
