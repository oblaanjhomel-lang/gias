<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\Institute;
use App\Models\Program;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** GET /api/partners/{partner}: one partner, 4 slots, an active BSIT and an active BSAB intern. */
class PartnerDetailTest extends TestCase
{
    use RefreshDatabase;

    private Program $bsit;

    private Program $bsab;

    private IndustryPartner $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $this->bsab = Program::create(['code' => 'BSAB', 'name' => 'BS Agribusiness']);
        $this->partner = $this->partner('Alpha Foods');
        $this->partner->programs()->sync([$this->bsit->id]);

        foreach (['Networking' => true, 'Retired skill' => false] as $name => $active) {
            $skill = Skill::create(['program_id' => $this->bsit->id, 'name' => $name, 'is_active' => $active]);
            DB::table('partner_skill')->insert([
                'industry_partner_id' => $this->partner->id, 'program_id' => $this->bsit->id, 'skill_id' => $skill->id, 'importance' => 2,
            ]);
        }

        $this->deploy('Ana Cruz', $this->bsit);
        $this->deploy('Ben Diaz', $this->bsab);
        $this->deploy('Carl Past', $this->bsit, DeploymentStatus::Completed);
    }

    private function partner(string $company, UserStatus $status = UserStatus::Active): IndustryPartner
    {
        return IndustryPartner::factory()
            ->for(User::factory()->role(UserRole::Partner)->status($status))
            ->create(['company_name' => $company, 'intern_slots' => 4]);
    }

    private function deploy(string $name, Program $program, DeploymentStatus $status = DeploymentStatus::Active): void
    {
        $student = Student::factory()
            ->for(User::factory()->role(UserRole::Student)->state(['name' => $name, 'program_id' => $program->id]))
            ->create();
        Deployment::create([
            'student_id' => $student->id, 'industry_partner_id' => $this->partner->id,
            'status' => $status, 'start_date' => '2026-09-01',
        ]);
    }

    private function viewer(UserRole $role, array $attributes = []): User
    {
        return User::factory()->role($role)->create($attributes);
    }

    private function open(User $viewer, ?IndustryPartner $partner = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($viewer, 'web')->getJson('/api/partners/'.($partner ?? $this->partner)->user_id);
    }

    public function test_admin_sees_the_profile_programs_needed_skills_and_every_current_intern(): void
    {
        $this->open($this->viewer(UserRole::Admin))->assertOk()
            ->assertJsonPath('data.id', $this->partner->user_id)
            ->assertJsonPath('data.company_name', 'Alpha Foods')
            ->assertJsonPath('data.email', $this->partner->user->email)
            ->assertJsonPath('data.address', $this->partner->address)
            ->assertJsonPath('data.intern_slots', 4)
            ->assertJsonPath('data.filled', 2)
            ->assertJsonPath('data.open', 2)
            ->assertJsonPath('data.programs', [[
                'id' => $this->bsit->id, 'code' => 'BSIT', 'name' => 'BS Information Technology',
                'skills' => [['name' => 'Networking', 'importance' => 2]],
            ]])
            ->assertJsonPath('data.interns.*.name', ['Ana Cruz', 'Ben Diaz'])
            ->assertJsonPath('data.interns.0.program', 'BSIT')
            ->assertJsonPath('data.interns.0.start_date', '2026-09-01');
    }

    public function test_deans_and_coordinators_see_only_their_own_students_by_name(): void
    {
        $institute = Institute::create(['code' => 'IX', 'name' => 'Institute X']);
        $this->bsab->forceFill(['institute_id' => $institute->id])->save();

        $this->open($this->viewer(UserRole::Dean, ['institute_id' => $institute->id]))->assertOk()
            ->assertJsonPath('data.filled', 2)
            ->assertJsonPath('data.interns.*.name', ['Ben Diaz']);
        $this->open($this->viewer(UserRole::Coordinator, ['program_id' => $this->bsit->id]))->assertOk()
            ->assertJsonPath('data.filled', 2)
            ->assertJsonPath('data.interns.*.name', ['Ana Cruz']);
    }

    public function test_a_student_sees_no_contacts_address_skills_or_interns(): void
    {
        $data = $this->open($this->viewer(UserRole::Student, ['program_id' => $this->bsit->id]))->assertOk()
            ->assertJsonPath('data.open', 2)
            ->assertJsonPath('data.programs', [['id' => $this->bsit->id, 'code' => 'BSIT', 'name' => 'BS Information Technology']])
            ->json('data');

        foreach (['address', 'contact_person', 'contact_number', 'email', 'interns'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $data);
        }
    }

    public function test_a_partner_sees_only_their_own_company(): void
    {
        $this->open($this->partner->user)->assertOk()
            ->assertJsonPath('data.interns.*.name', ['Ana Cruz', 'Ben Diaz']);
        $this->open($this->partner('Bravo Tech')->user)->assertForbidden();
    }

    public function test_only_admins_and_deans_can_open_a_partner_that_is_not_active(): void
    {
        $pending = $this->partner('Pending Corp.', UserStatus::Pending);

        $this->open($this->viewer(UserRole::Admin), $pending)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->open($this->viewer(UserRole::Dean), $pending)->assertOk();
        $this->open($this->viewer(UserRole::Coordinator, ['program_id' => $this->bsit->id]), $pending)->assertNotFound();
        $this->open($this->viewer(UserRole::Student, ['program_id' => $this->bsit->id]), $pending)->assertNotFound();
    }

    public function test_guests_and_ids_of_other_accounts_are_refused(): void
    {
        $this->getJson('/api/partners/'.$this->partner->user_id)->assertUnauthorized();

        $admin = $this->viewer(UserRole::Admin);
        $this->actingAs($admin, 'web')->getJson('/api/partners/'.$admin->id)->assertNotFound();
    }
}
