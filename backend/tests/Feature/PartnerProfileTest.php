<?php

namespace Tests\Feature;

use App\Models\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

class PartnerProfileTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
    }

    public function test_needed_skills_are_set_per_accepted_program(): void
    {
        $agri = Skill::create(['program_id' => $this->bsab->id, 'name' => 'Crop production']);
        $partner = $this->partner('Hiring Co', self::TAGUM, 3, accepts: []);
        $this->actingAs($partner->user, 'web');

        // Not accepted yet → 422.
        $this->putJson('/api/partner/skills', ['program_id' => $this->bsit->id, 'skills' => [['skill_id' => $this->skill('web')->id, 'importance' => 2]]])
            ->assertUnprocessable()->assertJsonValidationErrors('program_id');

        $this->putJson('/api/partner/programs', ['program_ids' => [$this->bsit->id, $this->bsab->id]])
            ->assertOk()->assertJsonPath('data.0.code', 'BSAB')->assertJsonCount(2, 'data');

        $this->putJson('/api/partner/skills', ['program_id' => $this->bsit->id, 'skills' => [
            ['skill_id' => $this->skill('web')->id, 'importance' => 2],
            ['skill_id' => $this->skill('data')->id, 'importance' => 1],
        ]])->assertOk()->assertJsonCount(2, 'data');
        $this->putJson('/api/partner/skills', ['program_id' => $this->bsab->id, 'skills' => [['skill_id' => $agri->id, 'importance' => 1]]])->assertOk();

        // A skill of another program, or a bad importance → 422.
        $this->putJson('/api/partner/skills', ['program_id' => $this->bsit->id, 'skills' => [['skill_id' => $agri->id, 'importance' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('skills.0.skill_id');
        $this->putJson('/api/partner/skills', ['program_id' => $this->bsit->id, 'skills' => [['skill_id' => $this->skill('web')->id, 'importance' => 3]]])
            ->assertUnprocessable()->assertJsonValidationErrors('skills.0.importance');

        $this->getJson("/api/partner/skills?program_id={$this->bsit->id}")->assertOk()
            ->assertJsonPath('data.0.name', 'Data analysis')->assertJsonPath('data.1.importance', 2);
        $this->getJson("/api/partner/skills?program_id={$this->bsab->id}")->assertOk()
            ->assertJsonPath('data.0.name', 'Crop production')
            ->assertJsonPath('meta.available', [['id' => $agri->id, 'name' => 'Crop production']]);
        $this->getJson('/api/partner/skills')->assertUnprocessable()->assertJsonValidationErrors('program_id');

        // Removing a program removes its needed skills.
        $this->putJson('/api/partner/programs', ['program_ids' => [$this->bsab->id]])->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(0, DB::table('partner_skill')->where('industry_partner_id', $partner->id)->where('program_id', $this->bsit->id)->count());
        $this->assertSame(1, DB::table('partner_skill')->where('industry_partner_id', $partner->id)->count());
        $this->getJson("/api/partner/skills?program_id={$this->bsit->id}")->assertUnprocessable();
    }

    public function test_preferred_traits(): void
    {
        $partner = $this->partner('Hiring Co', self::TAGUM, 3);
        $this->actingAs($partner->user, 'web');

        $this->getJson('/api/partner/trait-preferences')->assertOk()->assertJsonPath('data.traits', []);
        $this->putJson('/api/partner/trait-preferences', ['traits' => ['agreeableness', 'conscientiousness']])
            ->assertOk()->assertJsonPath('data.traits', ['conscientiousness', 'agreeableness']); // Big Five order
        $this->putJson('/api/partner/trait-preferences', ['traits' => ['neuroticism']])->assertUnprocessable()->assertJsonValidationErrors('traits.0');
        $this->putJson('/api/partner/trait-preferences', ['traits' => []])->assertOk()->assertJsonPath('data.traits', []);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->student($this->bsit, self::TAGUM)->user, 'web')
            ->putJson('/api/partner/trait-preferences', ['traits' => []])->assertForbidden();
    }
}
