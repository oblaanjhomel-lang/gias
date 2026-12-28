<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\IndustryPartner;
use App\Models\Institute;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Viewing a past school year (X-School-Year header). Today is in AY 2026–2027.
 *
 * AY 2025–2026: Ana finished at Old Host (closed since, an inactive partner), Ben (BSAB) finished
 * at Farm Co, Cara withdrew from Farm Co, Dan was never placed; all archived.
 * Carry started in AY 2025–2026 and is still on OJT. AY 2026–2027: Nina is on OJT at Farm Co.
 */
class PastSchoolYearTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private SchoolYear $past;

    private SchoolYear $current;

    private IndustryPartner $farm;

    private IndustryPartner $oldHost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
        $this->travelTo('2026-12-17 09:00');
        $this->past = SchoolYear::create(['ay_start' => 2025, 'is_current' => false]);
        $this->current = SchoolYear::create(['ay_start' => 2026, 'is_current' => true]);
        $this->farm = $this->partner('Farm Co', self::TAGUM, 5);
        $this->oldHost = $this->partner('Old Host', self::PANABO, 3, status: UserStatus::Inactive);

        $ana = $this->placed('Ana', $this->past, $this->oldHost, '2025-09-01', DeploymentStatus::Closed, ['algorithm_used' => 'wsm', 'rank_wsm' => 2]);
        Evaluation::create([
            'deployment_id' => $ana->id, 'type' => 'final', 'status' => 'reviewed', 'ratings' => [],
            'partner_mean' => 4, 'coordinator_rating' => 5, 'final_rating' => 4.3,
        ]);
        $this->placed('Ben', $this->past, $this->farm, '2026-01-12', DeploymentStatus::Completed, program: 'bsab');
        $this->placed('Cara', $this->past, $this->farm, '2025-09-01', DeploymentStatus::Withdrawn);
        $this->enrolled('Dan', $this->past, UserStatus::Inactive);
        $this->placed('Carry', $this->past, $this->farm, '2026-06-15', DeploymentStatus::Active);
        $this->placed('Nina', $this->current, $this->farm, '2026-09-01', DeploymentStatus::Active);
    }

    private function enrolled(string $name, ?SchoolYear $year, UserStatus $status, string $program = 'bsit'): Student
    {
        $student = $this->student($this->{$program}, self::TAGUM, status: $status, name: $name);
        $student->update(['school_year_id' => $year?->id]);

        return $student;
    }

    /** @param array<string, mixed> $more */
    private function placed(string $name, ?SchoolYear $year, IndustryPartner $partner, string $start, DeploymentStatus $status, array $more = [], string $program = 'bsit'): Deployment
    {
        $student = $this->enrolled($name, $year, $status === DeploymentStatus::Active ? UserStatus::Active : UserStatus::Inactive, $program);

        return Deployment::create([
            'student_id' => $student->id, 'industry_partner_id' => $partner->id, 'status' => $status, 'start_date' => $start,
        ] + $more);
    }

    private function in(?int $year, ?User $viewer = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($viewer ?? $this->admin, 'web')->withHeaders($year === null ? [] : ['X-School-Year' => (string) $year]);
    }

    private function dean(): User
    {
        $institute = Institute::create(['code' => 'IX', 'name' => 'Institute X']);
        $this->bsab->forceFill(['institute_id' => $institute->id])->save();

        return User::factory()->role(UserRole::Dean)->create(['institute_id' => $institute->id]);
    }

    private function assertNames(array $expected, TestResponse $response, string $path): void
    {
        $this->assertEqualsCanonicalizing($expected, $response->assertOk()->json($path));
    }

    public function test_the_dropdown_lists_the_current_year_and_every_earlier_one_with_records(): void
    {
        // No school year was set for 2023, but it has a placement; 2024 has nothing.
        $this->placed('Zed', null, $this->farm, '2024-02-01', DeploymentStatus::Completed);

        $this->in(null, $this->coordinator)->getJson('/api/school-year-options')->assertOk()->assertExactJson(['data' => [
            ['ay_start' => 2026, 'label' => 'AY 2026–2027', 'is_current' => true],
            ['ay_start' => 2025, 'label' => 'AY 2025–2026', 'is_current' => false],
            ['ay_start' => 2023, 'label' => 'AY 2023–2024', 'is_current' => false],
        ]]);
        $this->in(null, $this->farm->user)->getJson('/api/school-year-options')->assertForbidden();
    }

    public function test_deployments_follow_the_selected_year_and_carried_over_ones_are_in_both(): void
    {
        $this->assertNames(['Carry', 'Nina'], $this->in(null)->getJson('/api/monitoring/deployments'), 'data.*.student.name');
        $this->assertNames(['Ana', 'Ben', 'Cara', 'Carry'], $this->in(2025)->getJson('/api/monitoring/deployments'), 'data.*.student.name');

        $this->in(2025)->getJson('/api/monitoring/summary')->assertOk()
            ->assertJsonPath('data.closed', 1)->assertJsonPath('data.completed', 1)->assertJsonPath('data.withdrawn', 1)->assertJsonPath('data.active', 1);
    }

    public function test_a_past_year_keeps_the_viewers_own_scope(): void
    {
        $dean = $this->dean();

        $this->assertNames(['Ana', 'Cara', 'Carry'], $this->in(2025, $this->coordinator)->getJson('/api/monitoring/deployments'), 'data.*.student.name');
        $this->assertNames(['Ben'], $this->in(2025, $dean)->getJson('/api/monitoring/deployments'), 'data.*.student.name');
        $this->assertNames(['Ben'], $this->in(2025, $dean)->getJson('/api/placements/history'), 'data.*.name');
        $this->in(2025, $dean)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.stats.students', 1);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function changes(): array
    {
        return [
            'place a student' => ['POST', '/api/placements'],
            'approve a student' => ['POST', '/api/approvals/students/{student}/approve'],
            'complete a deployment' => ['POST', '/api/monitoring/deployments/{deployment}/complete'],
            'change the placement method' => ['PUT', '/api/placement-method'],
            'move a pin' => ['PATCH', '/api/map/partners/{partner}/location'],
        ];
    }

    #[DataProvider('changes')]
    public function test_a_past_year_is_view_only(string $method, string $url): void
    {
        $deployment = Deployment::query()->where('status', DeploymentStatus::Active)->firstOrFail();
        $url = strtr($url, ['{student}' => $deployment->student->user_id, '{deployment}' => $deployment->id, '{partner}' => $this->farm->user_id]);

        $this->in(2025)->json($method, $url)->assertConflict()
            ->assertJsonPath('message', 'AY 2025–2026 is view only. Go back to the current school year to make changes.');
        $this->assertSame(DeploymentStatus::Active, $deployment->refresh()->status);
    }

    public function test_the_header_is_checked_and_only_applies_to_admin_dean_and_coordinator(): void
    {
        $this->in(2025)->withHeaders(['X-School-Year' => '25; drop'])->getJson('/api/monitoring/summary')->assertUnprocessable();
        // The current (or a later) year is the normal page, and can be changed.
        $this->assertNames(['Carry', 'Nina'], $this->in(2026)->getJson('/api/monitoring/deployments'), 'data.*.student.name');
        $this->in(2026)->postJson('/api/placements')->assertUnprocessable();
        // Partners always see their current site.
        $this->in(2025, $this->farm->user)->getJson('/api/map/partners')->assertOk()
            ->assertJsonPath('features.0.properties.filled', 2)->assertJsonPath('features.0.properties.saturation', 'open');
        $this->in(2025, $this->farm->user)->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.role', 'partner')->assertJsonMissingPath('data.past_year');
    }

    public function test_the_dashboard_sums_up_how_the_year_ended(): void
    {
        $data = $this->in(2025)->getJson('/api/dashboard')->assertOk()->json('data');

        $this->assertSame('AY 2025–2026', $data['past_year']);
        $this->assertEquals([
            'students' => 5, 'placed' => 3, 'finished' => 2, 'ongoing' => 1, 'withdrawn' => 1, 'partners' => 2,
            'avg_final_rating' => 4.3, 'avg_final_descriptor' => $data['stats']['avg_final_descriptor'],
        ], $data['stats']);
        $this->assertSame([['Farm Co', 2], ['Old Host', 1]], array_map(fn (array $r) => [$r['company'], $r['interns']], $data['by_partner']));
        $this->assertSame([['BSAB', 1, 1], ['BSIT', 4, 2]], array_map(fn (array $r) => [$r['code'], $r['students'], $r['placed']], $data['by_program']));
    }

    public function test_the_map_shows_the_partners_that_hosted_that_year(): void
    {
        $features = $this->in(2025, $this->coordinator)->getJson('/api/map/partners?saturation[]=open')->assertOk()->json('features');

        // Old Host is inactive now, and the saturation filter doesn't apply. Ben is another program's.
        $this->assertSame([['Farm Co', 1, 0, 'past'], ['Old Host', 1, 0, 'past']], array_map(
            fn (array $f) => [$f['properties']['company_name'], $f['properties']['filled'], $f['properties']['open'], $f['properties']['saturation']], $features,
        ));
        $this->assertSame([['code' => 'BSIT', 'count' => 1]], $features[0]['properties']['interns_by_program']);
        $this->in(2025)->getJson('/api/map/partners')->assertOk()->assertJsonPath('features.0.properties.filled', 2);
        $this->in(2025)->getJson('/api/map/partners?program_id='.$this->bsab->id)->assertOk()
            ->assertJsonPath('features.*.properties.company_name', ['Farm Co']);
        $this->in(2025, $this->coordinator)->getJson('/api/map/summary')->assertOk()
            ->assertJsonPath('partners', 2)->assertJsonPath('interns_deployed', 2)->assertJsonPath('coverage', null);

        $dean = $this->dean();
        $this->in(2025, $dean)->getJson('/api/map/partners')->assertOk()
            ->assertJsonPath('features.*.properties.company_name', ['Farm Co'])->assertJsonPath('features.0.properties.filled', 1);
        $this->in(2025, $dean)->getJson('/api/map/summary')->assertOk()
            ->assertJsonPath('partners', 1)->assertJsonPath('interns_deployed', 1);
    }

    public function test_a_partner_page_lists_that_years_interns_even_if_the_partner_is_inactive_now(): void
    {
        $this->in(2025, $this->coordinator)->getJson("/api/partners/{$this->oldHost->user_id}")->assertOk()
            ->assertJsonPath('data.filled', 1)
            ->assertJsonPath('data.interns.0.name', 'Ana')->assertJsonPath('data.interns.0.status', 'closed');
        $this->in(2025, $this->coordinator)->getJson("/api/partners/{$this->farm->user_id}")->assertOk()
            ->assertJsonPath('data.filled', 1)->assertJsonPath('data.interns.*.name', ['Cara', 'Carry']);
        $this->in(2025)->getJson("/api/partners/{$this->farm->user_id}")->assertOk()->assertJsonPath('data.filled', 2);

        // Not in the current year, nor a partner that hosted no one.
        $this->in(null, $this->coordinator)->getJson("/api/partners/{$this->oldHost->user_id}")->assertNotFound();
        $never = $this->partner('Never Host', self::TAGUM, 2, status: UserStatus::Inactive);
        $this->in(2025, $this->coordinator)->getJson("/api/partners/{$never->user_id}")->assertNotFound();
    }

    public function test_placement_history_lists_every_student_of_the_year_with_their_placement(): void
    {
        $rows = collect($this->in(2025, $this->coordinator)->getJson('/api/placements/history')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(['Ana', 'Cara', 'Carry', 'Dan'], $rows->keys()->all());
        $this->assertSame(['Old Host', 'closed', 'wsm', 2], [
            $rows['Ana']['placement']['company_name'], $rows['Ana']['placement']['status'], $rows['Ana']['placement']['method'], $rows['Ana']['placement']['rank'],
        ]);
        $this->assertSame('withdrawn', $rows['Cara']['placement']['status']);
        $this->assertNull($rows['Dan']['placement']);

        $this->assertNames(['Ana'], $this->in(2025)->getJson('/api/placements/history?search=old+host'), 'data.*.name');
        $this->assertNames(['Ben'], $this->in(2025)->getJson('/api/placements/history?program_id='.$this->bsab->id), 'data.*.name');
    }

    public function test_approvals_and_test_results_list_that_years_students(): void
    {
        $this->enrolled('Rex', $this->past, UserStatus::Rejected);

        $this->assertNames(['Ana', 'Cara', 'Carry', 'Dan'], $this->in(2025, $this->coordinator)->getJson('/api/approvals/students'), 'data.*.name');
        $this->assertNames(['Rex'], $this->in(2025, $this->coordinator)->getJson('/api/approvals/students?status=rejected'), 'data.*.name');

        $results = "/api/assessments/{$this->fixtureAssessment($this->bsit)->id}/results";
        $this->assertNames(['Ana', 'Cara', 'Carry', 'Dan'], $this->in(2025, $this->coordinator)->getJson($results), 'data.*.student.name');
        $this->assertNames(['Carry', 'Nina'], $this->in(null, $this->coordinator)->getJson($results), 'data.*.student.name');
    }

    public function test_evaluations_and_exports_follow_the_selected_year(): void
    {
        $this->assertNames(['Ana', 'Ben', 'Carry'], $this->in(2025)->getJson('/api/evaluations'), 'data.*.student.name');
        $this->in(2025)->getJson('/api/evaluations/summary?type=final')->assertOk()->assertJsonPath('data.counts.reviewed', 1);
        $this->in(null)->getJson('/api/evaluations/summary?type=final')->assertOk()->assertJsonPath('data.counts.reviewed', 0);

        $this->assertStringContainsString('Ana', $this->in(2025)->get('/api/admin/evaluations/export?type=final')->streamedContent());
        $this->assertStringNotContainsString('Ana', $this->in(null)->get('/api/admin/evaluations/export?type=final')->streamedContent());

        $placements = $this->in(2025)->get('/api/admin/recommendations/export?type=placements')->streamedContent();
        $this->assertStringContainsString('Ana', $placements);
        $this->assertStringNotContainsString('Nina', $placements);
    }

    public function test_analytics_offers_only_that_years_terms_and_counts_its_students(): void
    {
        $this->in(2025, $this->coordinator)->getJson('/api/terms')->assertOk()
            ->assertJsonPath('data.terms.*.key', ['2025-2026-3', '2025-2026-2', '2025-2026-1'])
            ->assertJsonPath('data.current.key', '2025-2026-3'); // Carry started in the midyear

        $first = $this->in(2025, $this->coordinator)->getJson('/api/analytics/overview?term=2025-2026-1')->assertOk();
        $first->assertJsonPath('data.kpis.placement_rate.numerator', 1)->assertJsonPath('data.kpis.placement_rate.denominator', 4);
        // A term outside the year falls back to the year's own.
        $this->in(2025, $this->coordinator)->getJson('/api/analytics/overview?term=2026-2027-1')->assertOk()
            ->assertJsonPath('data.scope.term.key', '2025-2026-3');
        $this->in(2025, $this->coordinator)->get('/api/reports/deployments?format=csv')->assertOk()
            ->assertDownload('gias-deployments-2025-2026-3.csv');
    }

    public function test_nothing_is_filtered_before_a_school_year_is_set(): void
    {
        $this->past->delete();
        Student::query()->update(['school_year_id' => null]);
        $this->current->delete();

        $this->in(null)->getJson('/api/monitoring/deployments')->assertOk()->assertJsonPath('meta.scope_total', 5);
    }
}
