<?php

namespace Tests\Feature;

use App\Models\RecommendationFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * WSM settings and CSV exports. The global skills-list tests moved to ProgramSkillTest and
 * PartnerProfileTest when skills became per program (Module 5R).
 */
class SkillsAndSettingsTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
    }

    // Settings

    public function test_recommendation_settings(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->getJson('/api/admin/recommendation-settings')
            ->assertOk()
            ->assertJsonPath('data.weight_coverage', 40)
            ->assertJsonPath('data.slot_saturation', 5)
            ->assertJsonPath('data.fuzzy.rules.0', ['fit' => 'high', 'distance' => 'near', 'then' => 'excellent']);

        $this->putJson('/api/admin/recommendation-settings', [
            'weight_coverage' => 10, 'weight_proficiency' => 10, 'weight_proximity' => 0, 'weight_slots' => 0,
            'proximity_zero_km' => 50, 'slot_saturation' => 2,
        ])->assertOk()
            ->assertJsonPath('data.normalised_weights.coverage', 0.5)
            ->assertJsonPath('data.updated_by', $this->admin->name);

        $this->putJson('/api/admin/recommendation-settings', [
            'weight_coverage' => 0, 'weight_proficiency' => 0, 'weight_proximity' => 0, 'weight_slots' => 0,
            'proximity_zero_km' => 50, 'slot_saturation' => 2,
        ])->assertUnprocessable()->assertJsonValidationErrors('weights');

        $this->putJson('/api/admin/recommendation-settings', [
            'weight_coverage' => 101, 'weight_proficiency' => 0, 'weight_proximity' => 0, 'weight_slots' => 0,
            'proximity_zero_km' => 5, 'slot_saturation' => 51,
        ])->assertUnprocessable()->assertJsonValidationErrors(['weight_coverage', 'proximity_zero_km', 'slot_saturation']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->getJson('/api/admin/recommendation-settings')->assertForbidden();
    }

    // Export

    public function test_csv_exports(): void
    {
        $student = $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Juan Dela Cruz');
        $partner = $this->partner('=HYPERLINK("http://x")', self::TAGUM, 2, ['web' => 2]);
        $this->actingAs($this->admin, 'web')->postJson('/api/placements', [
            'student_id' => $student->user_id, 'partner_id' => $partner->user_id, 'algorithm' => 'fuzzy', 'start_date' => '2026-09-01',
        ])->assertCreated();
        RecommendationFeedback::create([
            'student_id' => $student->id, 'algorithm' => 'wsm', 'rating' => 5, 'comment' => 'Spot on',
            'rated_by' => $this->admin->id, 'snapshot' => [],
        ]);

        $placements = $this->get('/api/admin/recommendations/export?type=placements');
        $placements->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $lines = array_map('str_getcsv', explode("\n", trim(ltrim($placements->streamedContent(), "\xEF\xBB\xBF"))));
        $this->assertSame(['student', 'program', 'partner', 'algorithm_used', 'rank_cos', 'rank_wsm', 'rank_fuzzy', 'date', 'status'], $lines[0]);
        $this->assertSame(['Juan Dela Cruz', 'BSIT', '\'=HYPERLINK("http://x")', 'fuzzy', '1', '1', '1', '2026-09-01', 'active'], $lines[1]);

        $feedback = $this->get('/api/admin/recommendations/export?type=feedback');
        $lines = array_map('str_getcsv', explode("\n", trim(ltrim($feedback->streamedContent(), "\xEF\xBB\xBF"))));
        $this->assertSame(['student', 'program', 'algorithm', 'rating', 'comment', 'rated_by', 'date'], $lines[0]);
        $this->assertSame(['Juan Dela Cruz', 'BSIT', 'wsm', '5', 'Spot on', $this->admin->name, now()->toDateString()], $lines[1]);

        $this->getJson('/api/admin/recommendations/export?type=other')->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->get('/api/admin/recommendations/export?type=placements')->assertForbidden();
    }
}
