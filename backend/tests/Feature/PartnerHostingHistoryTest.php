<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Revision R3: a partner's hosting history is COUNTS per academic term and program, for every
 * status (closed and withdrawn included), over the last 8 terms. "Today" is 17 Nov 2026
 * (AY 2026–2027 · 1st Semester).
 */
class PartnerHostingHistoryTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private IndustryPartner $host;

    /** @var list<Student> */
    private array $interns = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();
        $this->host = $this->partner('Host Co', self::TAGUM, 10);
    }

    private function hosted(string $program, string $start, DeploymentStatus $status, ?IndustryPartner $at = null): void
    {
        $student = $this->student($program === 'BSIT' ? $this->bsit : $this->bsab, self::TAGUM, name: 'Intern '.count($this->interns));
        $this->interns[] = $student;
        Deployment::create([
            'student_id' => $student->id, 'industry_partner_id' => ($at ?? $this->host)->id,
            'status' => $status, 'start_date' => $start,
        ]);
    }

    public function test_counts_per_term_and_program_with_totals(): void
    {
        $this->hosted('BSIT', '2026-09-01', DeploymentStatus::Active);
        $this->hosted('BSIT', '2026-08-03', DeploymentStatus::Closed);
        $this->hosted('BSIT', '2026-09-14', DeploymentStatus::Completed);
        $this->hosted('BSAB', '2026-09-01', DeploymentStatus::Withdrawn);
        $this->hosted('BSIT', '2026-06-02', DeploymentStatus::Closed);      // Midyear 2025–2026
        $this->hosted('BSAB', '2026-01-12', DeploymentStatus::Completed);   // 2nd Sem 2025–2026
        $this->hosted('BSIT', '2023-09-01', DeploymentStatus::Completed);   // older than 8 terms
        $this->hosted('BSIT', '2026-09-01', DeploymentStatus::Active, $this->partner('Elsewhere', self::PANABO, 3));

        $response = $this->actingAs($this->host->user, 'web')->getJson('/api/partner/hosting-history')->assertOk();

        $response->assertExactJson([
            'data' => [
                ['term_key' => '2026-2027-1', 'term_label' => 'AY 2026–2027 · 1st Semester', 'program' => ['code' => 'BSAB', 'name' => 'BS Agribusiness'],
                    'hosted' => 1, 'completed' => 0, 'withdrawn' => 1, 'active' => 0],
                ['term_key' => '2026-2027-1', 'term_label' => 'AY 2026–2027 · 1st Semester', 'program' => ['code' => 'BSIT', 'name' => 'BS Information Technology'],
                    'hosted' => 3, 'completed' => 2, 'withdrawn' => 0, 'active' => 1],
                ['term_key' => '2025-2026-3', 'term_label' => 'AY 2025–2026 · Midyear', 'program' => ['code' => 'BSIT', 'name' => 'BS Information Technology'],
                    'hosted' => 1, 'completed' => 1, 'withdrawn' => 0, 'active' => 0],
                ['term_key' => '2025-2026-2', 'term_label' => 'AY 2025–2026 · 2nd Semester', 'program' => ['code' => 'BSAB', 'name' => 'BS Agribusiness'],
                    'hosted' => 1, 'completed' => 1, 'withdrawn' => 0, 'active' => 0],
            ],
            'meta' => ['totals' => ['hosted' => 6, 'completed' => 4, 'withdrawn' => 1, 'active' => 1], 'terms' => 8],
        ]);

        $json = $response->getContent();
        foreach ($this->interns as $student) {
            foreach ([$student->user->name, $student->user->email, $student->student_number] as $value) {
                $this->assertStringNotContainsString($value, $json);
            }
        }
        $this->assertStringNotContainsString('"id"', $json);
    }

    public function test_a_partner_with_no_interns_gets_empty_totals(): void
    {
        $this->hosted('BSIT', '2026-09-01', DeploymentStatus::Active, $this->partner('Elsewhere', self::PANABO, 3));

        $this->actingAs($this->host->user, 'web')->getJson('/api/partner/hosting-history')
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['totals' => ['hosted' => 0, 'completed' => 0, 'withdrawn' => 0, 'active' => 0], 'terms' => 8]]);
    }

    public function test_only_partners_can_see_it(): void
    {
        // Wrong role: the role middleware answers 403 in this codebase (see the report).
        foreach ([$this->admin, $this->coordinator, $this->student($this->bsit, self::TAGUM)->user] as $user) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user, 'web')->getJson('/api/partner/hosting-history')->assertForbidden();
        }
    }
}
