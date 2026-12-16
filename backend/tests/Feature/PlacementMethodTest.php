<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\PlacementMethod;
use App\Enums\UserRole;
use App\Models\Deployment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * A program's placement method: skills (the skills test + recommenders) or random draw (no
 * skills test; GIAS draws the students in random order and gives each the nearest partner with
 * an open slot). BSAB is the random-draw program here; BSIT stays skills-based.
 */
class PlacementMethodTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private User $bsabCoordinator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
        $this->bsabCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function randomDraw(Program $program): void
    {
        $program->update(['placement_method' => PlacementMethod::RandomDraw]);
    }

    /** A BSAB student who never took any skills test. */
    private function bsabStudent(?array $home, string $name): Student
    {
        return $this->student($this->bsab, $home, name: $name, ready: false);
    }

    // The setting

    public function test_a_coordinator_switches_their_programs_method_and_placements_are_kept(): void
    {
        $this->as($this->bsabCoordinator);
        $this->getJson('/api/placement-method')
            ->assertOk()
            ->assertJsonPath('data', [
                'program_id' => $this->bsab->id, 'program_code' => 'BSAB', 'placement_method' => 'skills',
                'active_placements' => 0, 'locked' => false,
            ]);

        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw'])
            ->assertOk()
            ->assertJsonPath('data.placement_method', 'random_draw');
        $this->assertSame(PlacementMethod::RandomDraw, $this->bsab->fresh()->placement_method);

        // With placements active it can still switch; the placement stays.
        $deployment = $this->deploy($this->bsabStudent(self::TAGUM, 'Placed Intern'), $this->partner('Farm Co', self::TAGUM, 2, accepts: [$this->bsab]));
        $this->getJson('/api/placement-method')->assertJsonPath('data.locked', false)->assertJsonPath('data.active_placements', 1);
        $this->putJson('/api/placement-method', ['placement_method' => 'skills'])->assertOk()->assertJsonPath('data.placement_method', 'skills');
        $this->assertSame(PlacementMethod::Skills, $this->bsab->fresh()->placement_method);
        $this->assertSame(DeploymentStatus::Active, $deployment->fresh()->status);
    }

    public function test_with_the_lock_on_the_method_only_changes_while_no_placement_is_active(): void
    {
        config(['gias.lock_placement_method' => true]);
        $this->as($this->bsabCoordinator);
        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw'])->assertOk();

        // A placement starts the term: locked (saving the same method is harmless).
        $deployment = $this->deploy($this->bsabStudent(self::TAGUM, 'Placed Intern'), $this->partner('Farm Co', self::TAGUM, 2, accepts: [$this->bsab]));
        $this->getJson('/api/placement-method')->assertJsonPath('data.locked', true)->assertJsonPath('data.active_placements', 1);
        $this->putJson('/api/placement-method', ['placement_method' => 'skills'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['placement_method' => 'BSAB has 1 active placement']);
        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw'])->assertOk();
        $this->assertSame(PlacementMethod::RandomDraw, $this->bsab->fresh()->placement_method);

        // Once no placement is active (next term), it can change again.
        $deployment->update(['status' => DeploymentStatus::Completed]);
        $this->putJson('/api/placement-method', ['placement_method' => 'skills'])->assertOk()->assertJsonPath('data.locked', false);
    }

    public function test_only_the_programs_coordinator_or_an_admin_can_change_it(): void
    {
        $this->as($this->coordinator); // BSIT
        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw', 'program_id' => $this->bsab->id])->assertForbidden();

        $this->as($this->admin);
        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw'])->assertUnprocessable()->assertJsonValidationErrors('program_id');
        $this->putJson('/api/placement-method', ['placement_method' => 'lottery', 'program_id' => $this->bsab->id])->assertUnprocessable()->assertJsonValidationErrors('placement_method');
        $this->putJson('/api/placement-method', ['placement_method' => 'random_draw', 'program_id' => $this->bsab->id])->assertOk();

        $this->as($this->partner('Any Co', self::TAGUM, 1)->user);
        $this->getJson('/api/placement-method')->assertForbidden();
        $this->as($this->student($this->bsit, self::TAGUM)->user);
        $this->putJson('/api/placement-method', ['placement_method' => 'skills'])->assertForbidden();
    }

    // Random-draw students

    public function test_a_random_draw_student_needs_no_skills_test(): void
    {
        $this->randomDraw($this->bsab);
        $student = $this->bsabStudent(self::TAGUM, 'Lottery Intern');

        $this->as($student->user);
        $this->getJson('/api/student/assessment')->assertOk()->assertJsonPath('data.required', false)->assertJsonPath('data.available', false);
        $this->postJson('/api/student/assessment/start')->assertConflict();
        $this->getJson('/api/student/recommendations')->assertOk()->assertJsonCount(0, 'data');

        $this->as($this->bsabCoordinator);
        $row = collect($this->getJson('/api/recommendations/students')->assertOk()->json('data'))->firstWhere('name', 'Lottery Intern');
        $this->assertSame(['status' => 'not_required', 'ready' => true], $row['assessment']);
        $this->assertSame('random_draw', $row['placement_method']);
    }

    public function test_the_draw_gives_each_student_the_nearest_partner_with_an_open_slot(): void
    {
        $this->randomDraw($this->bsab);
        $this->bsabStudent(self::TAGUM, 'Tagum Intern');
        $this->bsabStudent(self::DAVAO, 'Davao Intern');
        $tagum = $this->partner('Tagum Farm', self::TAGUM, 1, accepts: [$this->bsab]);
        $davao = $this->partner('Davao Farm', self::DAVAO, 1, accepts: [$this->bsab]);
        $this->partner('Full Farm', self::TAGUM, 0, accepts: [$this->bsab]);
        $this->partner('IT Only', self::TAGUM, 5); // doesn't accept BSAB
        $this->student($this->bsit, self::TAGUM, name: 'Skills Intern');

        $this->as($this->bsabCoordinator);
        $plan = $this->postJson('/api/recommendations/draft', ['algorithm' => 'random'])->assertOk()->json('data');

        $this->assertSame('random', $plan['algorithm']);
        $pairs = collect($plan['proposals'])->mapWithKeys(fn (array $p) => [$p['student']['name'] => $p['partner']['company_name']])->all();
        ksort($pairs);
        // Whatever the draw order, each nearest partner still has its slot.
        $this->assertSame(['Davao Intern' => 'Davao Farm', 'Tagum Intern' => 'Tagum Farm'], $pairs);
        $this->assertNull($plan['proposals'][0]['score']);
        $this->assertSame(0.0, (float) collect($plan['proposals'])->firstWhere('partner.id', $tagum->user_id)['distance_km']);
        $this->assertSame([], $plan['unassigned']);
        $this->assertSame([], $plan['not_assessed']);

        // The skills draft leaves random-draw students out (and vice versa).
        $this->as($this->admin);
        $skills = $this->postJson('/api/recommendations/draft', ['algorithm' => 'wsm'])->assertOk()->json('data');
        $this->assertNotContains('Tagum Intern', collect($skills['proposals'])->pluck('student.name')->all());
        $this->assertNotContains('Tagum Intern', collect($skills['not_assessed'])->pluck('name')->all());
        $this->assertNotContains('Skills Intern', collect($this->postJson('/api/recommendations/draft', ['algorithm' => 'random'])->json('data.proposals'))->pluck('student.name')->all());
        $this->assertNotNull($davao);
    }

    public function test_when_the_slots_run_out_the_rest_are_unassigned_and_no_home_gets_any_open_partner(): void
    {
        $this->randomDraw($this->bsab);
        $this->bsabStudent(null, 'No Home A');
        $this->bsabStudent(null, 'No Home B');
        $only = $this->partner('Only Farm', self::PANABO, 1, accepts: [$this->bsab]);

        $this->as($this->bsabCoordinator);
        $plan = $this->postJson('/api/recommendations/draft', ['algorithm' => 'random'])->assertOk()->json('data');

        $this->assertCount(1, $plan['proposals']);
        $this->assertSame($only->user_id, $plan['proposals'][0]['partner']['id']);
        $this->assertNull($plan['proposals'][0]['distance_km']);
        $this->assertCount(1, $plan['unassigned']);
        $this->assertNotSame($plan['proposals'][0]['student']['name'], $plan['unassigned'][0]['name']);
    }

    public function test_a_random_draw_placement_records_no_algorithm_ranks(): void
    {
        $this->randomDraw($this->bsab);
        $lottery = $this->bsabStudent(self::TAGUM, 'Lottery Intern');
        $skilled = $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Skills Intern');
        $farm = $this->partner('Farm Co', self::TAGUM, 3, accepts: [$this->bsab, $this->bsit]);
        $item = fn (Student $s, string $algorithm) => ['student_id' => $s->user_id, 'partner_id' => $farm->user_id, 'algorithm' => $algorithm, 'start_date' => '2026-09-01'];

        $this->as($this->admin);
        $this->postJson('/api/placements/batch', ['items' => [$item($skilled, 'random')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0' => 'doesn\'t place by random draw']);
        $this->postJson('/api/placements/batch', ['items' => [$item($lottery, 'wsm')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0' => 'places by random draw']);
        $this->postJson('/api/placements/batch', ['items' => [$item($lottery, 'random')]])->assertOk();

        $deployment = Deployment::query()->where('student_id', $lottery->id)->sole();
        $this->assertSame('random', $deployment->algorithm_used);
        $this->assertNull($deployment->rank_cos);
        $this->assertNull($deployment->rank_wsm);
        $this->assertNull($deployment->rank_fuzzy);
        $this->assertSame('random_draw', $deployment->recommendation_snapshot['placement_method']);
    }

    public function test_a_random_draw_student_lists_partners_nearest_first_and_cannot_be_rated(): void
    {
        $this->randomDraw($this->bsab);
        $student = $this->bsabStudent(self::TAGUM, 'Lottery Intern');
        $far = $this->partner('Davao Farm', self::DAVAO, 1, accepts: [$this->bsab]);
        $near = $this->partner('Tagum Farm', self::TAGUM, 1, accepts: [$this->bsab]);

        $this->as($this->bsabCoordinator);
        $this->getJson("/api/recommendations/students/{$student->user_id}")
            ->assertOk()
            ->assertJsonPath('data.student.placement_method', 'random_draw')
            ->assertJsonPath('data.rankings.wsm.0.partner_id', $near->user_id)
            ->assertJsonPath('data.rankings.wsm.1.partner_id', $far->user_id);

        $this->postJson("/api/recommendations/students/{$student->user_id}/feedback", ['algorithm' => 'wsm', 'rating' => 4])
            ->assertUnprocessable()->assertJsonValidationErrors(['algorithm' => 'random draw']);

        // A manual pick is still allowed.
        $this->postJson('/api/placements', ['student_id' => $student->user_id, 'partner_id' => $far->user_id, 'start_date' => '2026-09-01'])
            ->assertCreated();
        $this->assertSame('manual', Deployment::query()->where('student_id', $student->id)->sole()->algorithm_used);
    }

    public function test_partners_see_how_each_accepted_program_places(): void
    {
        $this->randomDraw($this->bsab);
        $partner = $this->partner('Farm Co', self::TAGUM, 2, accepts: [$this->bsab, $this->bsit]);
        $this->bsabStudent(self::TAGUM, 'Lottery Intern');

        $this->as($partner->user);
        $programs = collect($this->getJson('/api/partner/programs')->assertOk()->json('data'))->pluck('placement_method', 'code')->all();
        $this->assertSame(['BSAB' => 'random_draw', 'BSIT' => 'skills'], $programs);

        $summary = collect($this->getJson('/api/partner/matching-summary')->assertOk()->json('data'))->keyBy('program.code');
        $this->assertSame('random_draw', $summary['BSAB']['placement_method']);
        $this->assertSame(1, $summary['BSAB']['assessed_unplaced']);
        $this->assertSame(0, $summary['BSAB']['good_fit']);
    }
}
