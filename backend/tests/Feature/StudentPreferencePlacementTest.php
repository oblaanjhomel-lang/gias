<?php

namespace Tests\Feature;

use App\Enums\PlacementMethod;
use App\Enums\UserRole;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\PlacementPreference;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Student-preference placement: no skills test; each student ranks up to 3 partners that accept
 * their program, and the coordinator places by preference (earliest choices served first, each
 * student gets their highest choice with an open slot) and confirms. BSAB is the
 * student-preference program here; BSIT stays skills-based.
 */
class StudentPreferencePlacementTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private User $bsabCoordinator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
        $this->bsabCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
        $this->bsab->update(['placement_method' => PlacementMethod::StudentPreference]);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function bsabStudent(?array $home, string $name): Student
    {
        return $this->student($this->bsab, $home, name: $name, ready: false);
    }

    private function farm(string $company, ?array $at, int $slots): IndustryPartner
    {
        return $this->partner($company, $at, $slots, accepts: [$this->bsab]);
    }

    /**
     * @param  list<IndustryPartner>  $partners
     */
    private function choose(Student $student, array $partners): void
    {
        $this->as($student->user);
        $this->putJson('/api/student/placement-preferences', [
            'partner_ids' => array_map(fn (IndustryPartner $p) => $p->user_id, $partners),
        ])->assertOk();
    }

    // Student side

    public function test_a_student_ranks_partners_that_accept_their_program(): void
    {
        $student = $this->bsabStudent(self::TAGUM, 'Pref Intern');
        $far = $this->farm('Davao Farm', self::DAVAO, 2);
        $near = $this->farm('Tagum Farm', self::TAGUM, 1);
        $this->partner('IT Only', self::TAGUM, 5); // doesn't accept BSAB

        $this->as($student->user);
        $this->getJson('/api/student/placement-preferences')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.max_choices', 3)
            ->assertJsonPath('data.choices', [])
            ->assertJsonPath('data.options.0.company_name', 'Tagum Farm') // nearest first
            ->assertJsonPath('data.options.1.company_name', 'Davao Farm')
            ->assertJsonCount(2, 'data.options');

        $this->putJson('/api/student/placement-preferences', ['partner_ids' => [$far->user_id, $near->user_id]])
            ->assertOk()
            ->assertJsonPath('data.choices.0.choice', 1)
            ->assertJsonPath('data.choices.0.partner.id', $far->user_id)
            ->assertJsonPath('data.choices.1.partner.id', $near->user_id)
            ->assertJsonPath('data.choices.1.partner.distance_km', 0);

        // The skills test isn't needed, and the student's account says how their program places.
        $this->getJson('/api/student/assessment')->assertOk()->assertJsonPath('data.required', false);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.program.placement_method', 'student_preference');

        // An empty list clears the choices.
        $this->putJson('/api/student/placement-preferences', ['partner_ids' => []])->assertOk()->assertJsonPath('data.choices', []);
        $this->assertSame(0, PlacementPreference::query()->count());
    }

    public function test_invalid_choices_are_rejected(): void
    {
        $student = $this->bsabStudent(self::TAGUM, 'Pref Intern');
        [$a, $b, $c, $d] = [$this->farm('A Farm', self::TAGUM, 1), $this->farm('B Farm', self::TAGUM, 1), $this->farm('C Farm', self::TAGUM, 1), $this->farm('D Farm', self::TAGUM, 1)];
        $full = $this->farm('Full Farm', self::TAGUM, 0);
        $itOnly = $this->partner('IT Only', self::TAGUM, 5);
        $put = fn (array $ids) => $this->putJson('/api/student/placement-preferences', ['partner_ids' => $ids]);

        $this->as($student->user);
        $put([$a->user_id, $b->user_id, $c->user_id, $d->user_id])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids' => 'at most 3']);
        $put([$a->user_id, $a->user_id])->assertUnprocessable()->assertJsonValidationErrors('partner_ids.1');
        $put([$itOnly->user_id])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids' => 'doesn’t accept your program']);
        $put([$full->user_id])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids' => 'Full Farm has no open slot']);
        $this->assertSame(0, PlacementPreference::query()->count());

        // A placed student can't change their choices.
        $this->deploy($student, $a);
        $put([$b->user_id])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids' => 'already placed']);

        // Nor can a student whose program doesn't place by preference.
        $this->as($this->student($this->bsit, self::TAGUM)->user);
        $this->getJson('/api/student/placement-preferences')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.options', []);
        $put([$a->user_id])->assertUnprocessable()->assertJsonValidationErrors(['partner_ids' => 'doesn’t place students by preference']);
    }

    public function test_a_chosen_partner_that_fills_up_can_stay_on_the_list(): void
    {
        $student = $this->bsabStudent(self::TAGUM, 'Pref Intern');
        $farm = $this->farm('Busy Farm', self::TAGUM, 1);
        $other = $this->farm('Other Farm', self::TAGUM, 1);
        $this->choose($student, [$farm]);
        $this->deploy($this->bsabStudent(self::TAGUM, 'Someone Else'), $farm);

        $this->choose($student, [$farm, $other]);
        $this->assertSame([$farm->id, $other->id], $student->placementPreferences()->pluck('industry_partner_id')->all());
    }

    public function test_only_changing_the_choices_moves_the_student_to_the_back_of_the_queue(): void
    {
        $student = $this->bsabStudent(self::TAGUM, 'Pref Intern');
        [$a, $b] = [$this->farm('A Farm', self::TAGUM, 1), $this->farm('B Farm', self::TAGUM, 1)];

        $this->travelTo('2026-08-01 08:00');
        $this->choose($student, [$a, $b]);
        $this->travelTo('2026-08-02 08:00');
        $this->choose($student, [$a, $b]);
        $this->assertSame('2026-08-01 08:00', $student->placementPreferences()->first()->submitted_at->format('Y-m-d H:i'));

        $this->travelTo('2026-08-03 08:00');
        $this->choose($student, [$b, $a]);
        $this->assertSame('2026-08-03 08:00', $student->placementPreferences()->first()->submitted_at->format('Y-m-d H:i'));
    }

    public function test_only_students_use_the_choice_endpoints(): void
    {
        $this->as($this->bsabCoordinator);
        $this->getJson('/api/student/placement-preferences')->assertForbidden();
        $this->putJson('/api/student/placement-preferences', ['partner_ids' => []])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/student/placement-preferences')->assertUnauthorized();
    }

    // Coordinator side

    public function test_placing_by_preference_serves_the_earliest_choices_first(): void
    {
        $popular = $this->farm('Popular Farm', self::TAGUM, 1);
        $backup = $this->farm('Backup Farm', self::DAVAO, 1);
        $early = $this->bsabStudent(self::TAGUM, 'Early Intern');
        $late = $this->bsabStudent(self::TAGUM, 'Late Intern');
        $unlucky = $this->bsabStudent(self::TAGUM, 'Unlucky Intern');
        $this->bsabStudent(self::TAGUM, 'Undecided Intern');
        $this->student($this->bsit, self::TAGUM, name: 'Skills Intern');

        $this->travelTo('2026-08-01 08:00');
        $this->choose($early, [$popular, $backup]);
        $this->travelTo('2026-08-01 09:00');
        $this->choose($late, [$popular, $backup]);
        $this->travelTo('2026-08-01 10:00');
        $this->choose($unlucky, [$popular]);

        $this->as($this->bsabCoordinator);
        $plan = $this->postJson('/api/recommendations/draft', ['algorithm' => 'preference'])->assertOk()->json('data');

        $this->assertSame('preference', $plan['algorithm']);
        $this->assertSame(
            [['Early Intern', 'Popular Farm', 1], ['Late Intern', 'Backup Farm', 2]],
            array_map(fn (array $p) => [$p['student']['name'], $p['partner']['company_name'], $p['choice']], $plan['proposals']),
        );
        $this->assertNull($plan['proposals'][0]['score']);
        $this->assertSame(['Unlucky Intern'], array_column($plan['unassigned'], 'name'));
        $this->assertSame(['Undecided Intern'], array_column($plan['no_preferences'], 'name'));

        // The queue shows each student's choices, and no skills test is needed.
        $row = collect($this->getJson('/api/recommendations/students')->assertOk()->json('data'))->firstWhere('name', 'Late Intern');
        $this->assertSame(['Popular Farm', 'Backup Farm'], $row['preferences']);
        $this->assertSame('student_preference', $row['placement_method']);
        $this->assertSame(['status' => 'not_required', 'ready' => true], $row['assessment']);
        $this->getJson("/api/recommendations/students/{$late->user_id}")
            ->assertOk()
            ->assertJsonPath('data.student.preferences.1.company_name', 'Backup Farm');

        // The skills draft leaves preference students out.
        $this->as($this->admin);
        $skills = $this->postJson('/api/recommendations/draft', ['algorithm' => 'wsm'])->assertOk()->json('data');
        $this->assertNotContains('Early Intern', collect($skills['proposals'])->pluck('student.name')->merge(collect($skills['not_assessed'])->pluck('name'))->all());
    }

    public function test_a_coordinator_only_drafts_their_own_programs_students(): void
    {
        $farm = $this->partner('Shared Farm', self::TAGUM, 5, accepts: [$this->bsab, $this->bsit]);
        $this->bsit->update(['placement_method' => PlacementMethod::StudentPreference]);
        $this->choose($this->bsabStudent(self::TAGUM, 'BSAB Intern'), [$farm]);
        $this->choose($this->student($this->bsit, self::TAGUM, name: 'BSIT Intern'), [$farm]);

        $this->as($this->bsabCoordinator);
        $names = collect($this->postJson('/api/recommendations/draft', ['algorithm' => 'preference'])->assertOk()->json('data.proposals'))->pluck('student.name')->all();
        $this->assertSame(['BSAB Intern'], $names);
    }

    public function test_a_preference_placement_records_the_choices_and_no_algorithm_ranks(): void
    {
        $farm = $this->partner('Farm Co', self::TAGUM, 3, accepts: [$this->bsab, $this->bsit]);
        $pref = $this->bsabStudent(self::TAGUM, 'Pref Intern');
        $skilled = $this->student($this->bsit, self::TAGUM, ['web' => 3], name: 'Skills Intern');
        $this->choose($pref, [$farm]);
        $item = fn (Student $s, string $algorithm) => ['student_id' => $s->user_id, 'partner_id' => $farm->user_id, 'algorithm' => $algorithm, 'start_date' => '2026-09-01'];

        $this->as($this->admin);
        $this->postJson('/api/placements/batch', ['items' => [$item($skilled, 'preference')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0' => 'doesn\'t place by student preference']);
        $this->postJson('/api/placements/batch', ['items' => [$item($pref, 'random')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0' => 'doesn\'t place by random draw']);
        $this->postJson('/api/placements/batch', ['items' => [$item($pref, 'wsm')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0' => 'places by student preference']);
        $this->postJson('/api/placements/batch', ['items' => [$item($pref, 'preference')]])->assertOk();

        $deployment = Deployment::query()->where('student_id', $pref->id)->sole();
        $this->assertSame('preference', $deployment->algorithm_used);
        $this->assertNull($deployment->rank_wsm);
        $this->assertSame('student_preference', $deployment->recommendation_snapshot['placement_method']);
        $this->assertSame([['choice' => 1, 'partner_id' => $farm->user_id, 'company_name' => 'Farm Co']], $deployment->recommendation_snapshot['preferences']);
    }

    public function test_the_coordinator_can_switch_a_program_to_student_preference(): void
    {
        $this->bsab->update(['placement_method' => PlacementMethod::Skills]);

        $this->as($this->bsabCoordinator);
        $this->putJson('/api/placement-method', ['placement_method' => 'student_preference'])
            ->assertOk()
            ->assertJsonPath('data.placement_method', 'student_preference');
        $this->assertSame(PlacementMethod::StudentPreference, Program::query()->find($this->bsab->id)->placement_method);
    }
}
