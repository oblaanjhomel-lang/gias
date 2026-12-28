<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Institute;
use App\Models\Program;
use App\Models\User;
use App\Services\AssistantRecordsService;
use App\Services\RecipientService;
use Database\Seeders\InstituteSeeder;
use Database\Seeders\ProgramSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Institute Deans: accounts (admin only, one active per institute), and the admin pages held
 * to the dean's institute. Here BSIT belongs to IC (the dean's institute) and BSAB to IAAS.
 */
class DeanTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private Institute $ic;

    private Institute $iaas;

    private User $dean;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();

        $this->ic = Institute::create(['code' => 'IC', 'name' => 'Institute of Computing']);
        $this->iaas = Institute::create(['code' => 'IAAS', 'name' => 'Institute of Applied and Aquatic Sciences']);
        $this->bsit->update(['institute_id' => $this->ic->id]);
        $this->bsab->update(['institute_id' => $this->iaas->id]);
        $this->dean = User::factory()->role(UserRole::Dean)->create(['institute_id' => $this->ic->id]);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    // Accounts

    public function test_the_admin_creates_a_dean_who_gets_a_set_password_link(): void
    {
        Notification::fake();

        $this->as($this->admin)->postJson('/api/admin/deans', [
            'name' => 'Rosa Magbanua', 'email' => 'Rosa.Magbanua@dnsc.edu.ph', 'institute_id' => $this->iaas->id,
        ])->assertCreated()
            ->assertJsonPath('data.email', 'rosa.magbanua@dnsc.edu.ph')
            ->assertJsonPath('data.institute.code', 'IAAS')
            ->assertJsonPath('data.institute.programs.0.code', 'BSAB');

        $dean = User::firstWhere('email', 'rosa.magbanua@dnsc.edu.ph');
        $this->assertSame(UserRole::Dean, $dean->role);
        Notification::assertSentTo($dean, ResetPassword::class);
    }

    public function test_an_institute_has_one_active_dean(): void
    {
        $payload = ['name' => 'Second Dean', 'email' => 'second@dnsc.edu.ph', 'institute_id' => $this->ic->id];
        $this->as($this->admin)->postJson('/api/admin/deans', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('institute_id');

        // Replacing the dean: deactivate the old one, then add the new one.
        $this->patchJson("/api/admin/deans/{$this->dean->id}/status", ['status' => 'inactive'])->assertOk();
        $this->getJson('/api/admin/deans')->assertOk()
            ->assertJsonPath('meta.institutes_without_active_dean.0.code', 'IAAS')
            ->assertJsonPath('meta.institutes_without_active_dean.1.code', 'IC');
        $this->postJson('/api/admin/deans', $payload)->assertCreated();
        $this->patchJson("/api/admin/deans/{$this->dean->id}/status", ['status' => 'active'])
            ->assertUnprocessable()->assertJsonValidationErrors('institute_id');

        // The database refuses it too.
        $this->expectException(QueryException::class);
        User::factory()->role(UserRole::Dean)->create(['institute_id' => $this->ic->id]);
    }

    public function test_the_admin_edits_and_deletes_a_dean(): void
    {
        $this->as($this->admin)->putJson("/api/admin/deans/{$this->dean->id}", [
            'name' => 'New Name', 'email' => 'new.name@dnsc.edu.ph', 'institute_id' => $this->iaas->id,
        ])->assertOk()->assertJsonPath('data.name', 'New Name')->assertJsonPath('data.institute.code', 'IAAS');

        $this->putJson("/api/admin/deans/{$this->dean->id}", ['name' => 'X', 'email' => 'x@gmail.com'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'institute_id']);

        $this->deleteJson("/api/admin/deans/{$this->dean->id}")->assertNoContent();
        $this->assertModelMissing($this->dean);
        $this->getJson('/api/admin/institutes')->assertOk()->assertJsonCount(2, 'data');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function adminOnly(): array
    {
        return [
            'institutes' => ['GET', '/api/admin/institutes'],
            'list deans' => ['GET', '/api/admin/deans'],
            'create a dean' => ['POST', '/api/admin/deans'],
            'edit a dean' => ['PUT', '/api/admin/deans/{id}'],
            'dean status' => ['PATCH', '/api/admin/deans/{id}/status'],
            'delete a dean' => ['DELETE', '/api/admin/deans/{id}'],
            'start a school year' => ['POST', '/api/admin/school-years'],
            'change the matching weights' => ['PUT', '/api/admin/recommendation-settings'],
        ];
    }

    #[DataProvider('adminOnly')]
    public function test_only_the_admin_can(string $method, string $uri): void
    {
        $uri = str_replace('{id}', (string) $this->dean->id, $uri);

        foreach ([$this->dean, $this->coordinator] as $user) {
            $this->as($user)->json($method, $uri, ['ay_start' => 2027, 'status' => 'inactive'])->assertForbidden();
        }
    }

    public function test_a_dean_signs_in_and_can_view_the_school_wide_settings(): void
    {
        $this->postJson('/api/auth/login', ['email' => $this->dean->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.role', 'dean')
            ->assertJsonPath('data.institute.code', 'IC');

        $this->as($this->dean)->getJson('/api/admin/school-years')->assertOk();
        $this->getJson('/api/admin/recommendation-settings')->assertOk();
    }

    // Coordinators

    public function test_a_dean_manages_only_their_institutes_coordinators(): void
    {
        Notification::fake();
        $other = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
        $bsis = Program::create(['code' => 'BSIS', 'name' => 'BS Information Systems', 'institute_id' => $this->ic->id]);

        $this->as($this->dean)->getJson('/api/admin/coordinators')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->coordinator->id)
            ->assertJsonCount(1, 'meta.programs_without_active_coordinator')
            ->assertJsonPath('meta.programs_without_active_coordinator.0.code', 'BSIS');
        $this->getJson('/api/admin/programs')->assertOk()->assertJsonCount(2, 'data');

        $payload = ['name' => 'Liza Cruz', 'email' => 'liza@dnsc.edu.ph'];
        $this->postJson('/api/admin/coordinators', $payload + ['program_id' => $bsis->id])->assertCreated();

        $this->postJson('/api/admin/coordinators', ['email' => 'b@dnsc.edu.ph', 'program_id' => $this->bsab->id] + $payload)->assertForbidden();
        $this->putJson("/api/admin/coordinators/{$other->id}", ['name' => 'C', 'email' => 'c@dnsc.edu.ph', 'program_id' => $bsis->id])->assertForbidden();
        $this->patchJson("/api/admin/coordinators/{$other->id}/status", ['status' => 'inactive'])->assertForbidden();
        $this->deleteJson("/api/admin/coordinators/{$other->id}")->assertForbidden();
        // Nor move their own coordinator into another institute.
        $this->putJson("/api/admin/coordinators/{$this->coordinator->id}", [
            'name' => 'A', 'email' => 'a@dnsc.edu.ph', 'program_id' => $this->bsab->id,
        ])->assertForbidden();
        $this->assertSame(UserStatus::Active, $other->refresh()->status);
    }

    // Partners

    public function test_a_dean_approves_and_manages_industry_partners(): void
    {
        $pending = $this->partner('New Host', self::TAGUM, 3, status: UserStatus::Pending);

        $this->as($this->dean)->getJson('/api/approvals/counts')->assertOk()->assertJsonPath('partners_pending', 1);
        $this->postJson("/api/approvals/partners/{$pending->user_id}/approve")->assertOk();
        $this->assertSame(UserStatus::Active, $pending->user->refresh()->status);

        $this->getJson('/api/admin/partners')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/admin/partners/{$pending->user_id}/status", ['status' => 'inactive'])->assertOk();
        $this->getJson('/api/map/unlocated')->assertOk();
    }

    // Students, placements and records

    public function test_a_dean_sees_only_their_institutes_students_and_deployments(): void
    {
        $host = $this->partner('Host Co', self::TAGUM, 9, ['web' => 1], accepts: [$this->bsit, $this->bsab]);
        $mine = $this->student($this->bsit, self::TAGUM, ['web' => 2], name: 'Mine Placed');
        $theirs = $this->student($this->bsab, self::TAGUM, name: 'Theirs Placed');
        $waiting = $this->student($this->bsit, self::TAGUM, ['web' => 2], name: 'Mine Waiting');
        $theirsWaiting = $this->student($this->bsab, self::TAGUM, name: 'Theirs Waiting');
        $myPending = $this->student($this->bsit, null, status: UserStatus::Pending);
        $theirPending = $this->student($this->bsab, null, status: UserStatus::Pending);
        $deployed = $this->deploy($mine, $host);
        $theirDeployment = $this->deploy($theirs, $host);

        $this->as($this->dean);

        // Approvals
        $this->getJson('/api/approvals/students')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/approvals/students/{$theirPending->user_id}/approve")->assertForbidden();
        $this->postJson("/api/approvals/students/{$myPending->user_id}/approve")->assertOk();

        // Monitoring; asking for another institute's program shows nothing of it
        $this->getJson('/api/monitoring/deployments')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $deployed->id);
        $this->getJson("/api/monitoring/deployments?program_id={$this->bsab->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/monitoring/deployments/{$theirDeployment->id}")->assertForbidden();
        $this->patchJson("/api/placements/{$theirDeployment->id}/withdraw")->assertForbidden();
        $this->postJson("/api/monitoring/deployments/{$theirDeployment->id}/complete", ['force' => true, 'note' => 'Force it please'])->assertForbidden();

        // Recommendations
        $names = collect($this->getJson('/api/recommendations/students')->assertOk()->json('data'))->pluck('name');
        $this->assertContains($waiting->user->name, $names);
        $this->assertNotContains($theirsWaiting->user->name, $names);
        $this->getJson("/api/recommendations/students/{$theirsWaiting->user_id}")->assertForbidden();
        $this->getJson("/api/recommendations/students/{$waiting->user_id}")->assertOk();

        // Dashboard, map summary
        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.role', 'dean')
            ->assertJsonPath('data.stats.active_deployments', 1)
            ->assertJsonPath('data.stats.programs_without_coordinator', []);
        $this->getJson('/api/map/summary')->assertOk()->assertJsonPath('interns_deployed', 1);
    }

    public function test_a_dean_can_force_complete_a_deployment_in_their_institute(): void
    {
        $deployment = $this->deploy($this->student($this->bsit, null), $this->partner('Host Co', self::TAGUM, 2));

        $this->as($this->dean)->postJson("/api/monitoring/deployments/{$deployment->id}/complete", [
            'force' => true, 'note' => 'Hours were completed on paper before GIAS.',
        ])->assertOk();

        $this->assertSame(DeploymentStatus::Completed, $deployment->refresh()->status);
    }

    public function test_a_dean_sets_up_only_their_institutes_programs(): void
    {
        $this->as($this->dean);

        $this->getJson("/api/placement-method?program_id={$this->bsit->id}")->assertOk();
        $this->getJson("/api/placement-method?program_id={$this->bsab->id}")->assertForbidden();
        $this->getJson('/api/program-skills')->assertUnprocessable(); // must choose a program
        $this->postJson('/api/program-skills', ['name' => 'Robotics'])->assertUnprocessable()->assertJsonValidationErrors('program_id');
        $this->postJson('/api/program-skills', ['name' => 'Robotics', 'program_id' => $this->bsab->id])->assertForbidden();
        $this->postJson('/api/program-skills', ['name' => 'Robotics', 'program_id' => $this->bsit->id])->assertSuccessful();
        $this->putJson("/api/admin/programs/{$this->bsit->id}/required-hours", ['required_ojt_hours' => 500])->assertOk();
        $this->putJson("/api/admin/programs/{$this->bsab->id}/required-hours", ['required_ojt_hours' => 500])->assertForbidden();
    }

    public function test_analytics_reports_and_exports_cover_only_the_institute(): void
    {
        $host = $this->partner('Host Co', self::TAGUM, 9);
        $this->deploy($this->student($this->bsit, null, name: 'Mine Placed'), $host);
        $this->deploy($this->student($this->bsab, null, name: 'Theirs Placed'), $host);

        $placements = fn (User $user, string $query = '') => $this->as($user)
            ->getJson("/api/analytics/overview{$query}")->assertOk()->json('data.kpis.placements');

        // Same filters, different scope: the cached admin result is never served to the dean.
        $this->assertSame(2, $placements($this->admin));
        $this->assertSame(1, $placements($this->dean));
        $this->assertSame(0, $placements($this->dean, "?program_id={$this->bsab->id}"));
        $this->assertSame(['BSIT'], collect($this->getJson('/api/analytics/overview')->json('data.workload'))->pluck('program.code')->all());

        $downloads = [
            '/api/reports/deployments?format=csv', '/api/reports/algorithms?format=csv', '/api/admin/recommendations/export?type=placements',
        ];
        foreach ($downloads as $url) {
            $csv = $this->get($url)->assertOk()->streamedContent();
            $this->assertStringNotContainsString('Theirs Placed', $csv, $url);
        }
        $this->assertStringContainsString('Mine Placed', $csv);
        $this->assertStringNotContainsString('BSAB', $this->get('/api/reports/programs?format=csv')->assertOk()->streamedContent());
        $this->assertStringContainsString('"Host Co"', $this->get('/api/reports/partners?format=csv')->assertOk()->streamedContent());
        $this->get('/api/reports/deployments?format=pdf')->assertOk();
        $this->get('/api/admin/recommendations/export?type=feedback')->assertOk();
        $this->get('/api/admin/evaluations/export?type=final')->assertOk();
        $this->getJson('/api/admin/assistant/usage')->assertOk();
    }

    public function test_a_dean_without_an_institute_sees_no_student_data(): void
    {
        $this->deploy($this->student($this->bsit, null), $this->partner('Host Co', self::TAGUM, 2));
        $this->dean->update(['institute_id' => null]);

        $this->as($this->dean->refresh())->getJson('/api/monitoring/deployments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/analytics/overview')->assertOk()->assertJsonPath('data.kpis.placements', 0);
    }

    public function test_the_assistant_records_are_held_to_the_institute(): void
    {
        $this->student($this->bsit, null, name: 'Mine Only');
        $this->student($this->bsab, null, name: 'Theirs Only');

        $rows = app(AssistantRecordsService::class)->searchStudents($this->dean, null, null);

        $this->assertSame(['Mine Only'], array_column($rows, 'name'));
        $this->assertSame('/dean/monitoring', $rows[0]['link']);
    }

    public function test_deans_are_notified_with_the_admins(): void
    {
        $recipients = app(RecipientService::class);
        $ids = fn ($users) => $users->pluck('id')->sort()->values()->all();
        $iaasDean = User::factory()->role(UserRole::Dean)->create(['institute_id' => $this->iaas->id]);

        // BSAB has no coordinator: the admin and BSAB's own dean review.
        $this->assertSame([$this->admin->id, $iaasDean->id], $ids($recipients->programReviewers($this->bsab->id)));
        $this->assertSame([$this->coordinator->id], $ids($recipients->programReviewers($this->bsit->id)));
        $this->assertSame([$this->admin->id, $this->dean->id, $iaasDean->id], $ids($recipients->partnerReviewers()));
        $this->assertSame('/dean/approvals', $recipients->reviewPath($this->dean, 'approvals'));
    }

    // Seeder

    public function test_the_institute_seeder_links_every_program_and_can_run_twice(): void
    {
        $this->seed([ProgramSeeder::class, InstituteSeeder::class, InstituteSeeder::class]);

        $this->assertSame(['IAAS' => 4, 'IBPA' => 8, 'IC' => 2, 'ITED' => 6], Institute::query()
            ->withCount(['programs' => fn ($q) => $q->whereIn('code', array_keys(ProgramSeeder::PROGRAMS))])
            ->orderBy('code')->pluck('programs_count', 'code')->all());
        $this->assertSame(0, Program::whereIn('code', array_keys(ProgramSeeder::PROGRAMS))->whereNull('institute_id')->count());
    }
}
