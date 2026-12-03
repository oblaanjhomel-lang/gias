<?php

namespace Tests\Feature;

use App\Enums\AttemptStatus;
use App\Models\AssessmentAttempt;
use App\Models\Deployment;
use App\Models\Program;
use App\Models\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Module 5R changes to recommendations and placements: the readiness gate (a SUBMITTED skills
 * assessment), per-program candidates and vectors.
 */
class AssessmentGateTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
    }

    public function test_a_student_who_is_not_ready_cannot_be_recommended_or_placed(): void
    {
        $student = $this->student($this->bsit, self::TAGUM, name: 'Not Ready', ready: false);
        // Started but not submitted: still not ready.
        $this->submittedAttempt($student, $this->bsit)->update(['status' => AttemptStatus::InProgress, 'submitted_at' => null]);
        $partner = $this->partner('Open Co', self::TAGUM, 2);
        $this->actingAs($this->coordinator, 'web');
        Log::spy();

        $this->getJson("/api/recommendations/students/{$student->user_id}")
            ->assertStatus(409)
            ->assertJsonPath('reason', 'assessment_incomplete')
            ->assertJsonPath('status', ['status' => 'in_progress', 'ready' => false]);
        Log::shouldNotHaveReceived('error'); // an expected answer, not an error-log entry

        $this->postJson('/api/placements', ['student_id' => $student->user_id, 'partner_id' => $partner->user_id, 'start_date' => '2026-09-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['student_id' => "Not Ready hasn't completed the skills assessment."]);

        $ready = $this->student($this->bsit, self::TAGUM, name: 'Ready One');
        $this->postJson('/api/placements/batch', ['items' => [
            ['student_id' => $ready->user_id, 'partner_id' => $partner->user_id, 'start_date' => '2026-09-01'],
            ['student_id' => $student->user_id, 'partner_id' => $partner->user_id, 'start_date' => '2026-09-01'],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['items.1' => "hasn't completed the skills assessment."]);
        $this->assertSame(0, Deployment::count());

        $queue = collect($this->getJson('/api/recommendations/students')->assertOk()->json('data'))->keyBy('name');
        $this->assertFalse($queue['Not Ready']['assessment']['ready']);
        $this->assertTrue($queue['Ready One']['assessment']['ready']);
    }

    public function test_the_draft_lists_unassessed_students_separately(): void
    {
        $this->partner('Open Co', self::TAGUM, 3, ['web' => 2]);
        $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Ready');
        $this->student($this->bsit, self::TAGUM, name: 'Unassessed', ready: false);

        $data = $this->actingAs($this->admin, 'web')->postJson('/api/recommendations/draft', ['algorithm' => 'wsm'])->assertOk()->json('data');

        $this->assertSame(['Ready'], array_column(array_column($data['proposals'], 'student'), 'name'));
        $this->assertSame(['Unassessed'], array_column($data['not_assessed'], 'name'));
        $this->assertSame([], $data['unassigned']);
    }

    public function test_only_partners_accepting_the_program_are_ranked_with_that_programs_needs(): void
    {
        $agriSkill = Skill::create(['program_id' => $this->bsab->id, 'name' => 'Crop production']);
        $student = $this->student($this->bsit, self::TAGUM, ['web' => 3]);

        $itOnly = $this->partner('IT Only', self::TAGUM, 2, ['web' => 2]);
        $agriOnly = $this->partner('Agri Only', self::TAGUM, 2, accepts: [$this->bsab]);
        $both = $this->partner('Both Programs', self::TAGUM, 2, ['database' => 2], accepts: [$this->bsit, $this->bsab]);
        $both->skills()->attach($agriSkill->id, ['importance' => 2, 'program_id' => $this->bsab->id]);

        $data = $this->actingAs($this->admin, 'web')->getJson("/api/recommendations/students/{$student->user_id}")->assertOk()->json('data');

        $names = array_column($data['partners'], 'company_name');
        sort($names);
        $this->assertSame(['Both Programs', 'IT Only'], $names);
        $this->assertNotContains($agriOnly->user_id, array_column($data['rankings']['wsm'], 'partner_id'));

        // "Both Programs" is scored on its BSIT need (database) only, never on its BSAB need.
        $bothRow = collect($data['partners'])->firstWhere('id', $both->user_id);
        $this->assertSame(1, $bothRow['skills_needed']);
        $this->assertSame(0, $bothRow['skills_matched']);
        $this->assertSame($itOnly->user_id, $data['rankings']['cos'][0]['partner_id']);

        // Vectors run over the program's ACTIVE skills only.
        $this->assertSame(['Web development (PHP/Laravel)'], array_column($data['student']['skills'], 'name'));
    }

    public function test_partners_never_see_assessment_results_and_matching_is_per_program(): void
    {
        $partner = $this->partner('Hiring Co', self::TAGUM, 3, ['web' => 2], accepts: [$this->bsit, $this->bsab]);
        $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'IT Student');
        $this->student($this->bsab, self::TAGUM, name: 'Agri Student');
        $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Unassessed', ready: false);
        $this->actingAs($partner->user, 'web');

        // Revision R2: counts per accepted program only; the unassessed student isn't counted.
        Program::create(['code' => 'BSES', 'name' => 'BS Environmental Science']); // not accepted
        $rows = $this->getJson('/api/partner/matching-summary')->assertOk()->json('data');
        $this->assertSame(['BSAB', 'BSIT'], array_column(array_column($rows, 'program'), 'code'));
        $this->assertSame([1, 1], array_column($rows, 'assessed_unplaced'));

        // No assessment-result route is open to partners.
        $attempt = AssessmentAttempt::first();
        $this->getJson("/api/assessment-attempts/{$attempt->id}")->assertForbidden();
        $this->getJson('/api/student/assessment-results')->assertForbidden();
    }

    public function test_the_student_self_rating_endpoint_is_gone(): void
    {
        $student = $this->student($this->bsit, self::TAGUM, ['web' => 2]);
        $this->actingAs($student->user, 'web');

        $this->putJson('/api/student/skills', ['skills' => [['skill_id' => $this->skill('web')->id, 'level' => 3]]])->assertMethodNotAllowed();
        $this->getJson('/api/student/skills')->assertOk()->assertJsonPath('data.0.level', 2);
        $this->getJson('/api/skills')->assertNotFound();
    }
}
