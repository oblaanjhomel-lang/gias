<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\UserStatus;
use App\Events\DeploymentClosed;
use App\Events\DeploymentReopened;
use App\Models\DeploymentStatusEvent;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * School years set by the admin. Starting a new one archives the earlier year's students
 * (inactive), keeps those on an active placement until it ends, and moves pending
 * registrations into the new year. The semester still follows the calendar.
 */
class SchoolYearTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private SchoolYear $year2026;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFixtures();
        $this->travelTo('2026-12-17 09:00');
        $this->year2026 = SchoolYear::create(['ay_start' => 2026, 'is_current' => true, 'started_at' => now()]);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function enrolled(string $name, UserStatus $status = UserStatus::Active, ?SchoolYear $year = null): Student
    {
        $student = $this->student($this->bsit, self::TAGUM, status: $status, name: $name);
        $student->update(['school_year_id' => ($year ?? $this->year2026)->id]);

        return $student;
    }

    private function startYear(int $ayStart): array
    {
        $this->as($this->admin);

        return $this->postJson('/api/admin/school-years', ['ay_start' => $ayStart])->assertOk()->json('data');
    }

    public function test_starting_a_new_school_year_archives_the_previous_years_students(): void
    {
        $idle = $this->enrolled('Idle Intern');
        $finished = $this->enrolled('Finished Intern');
        $onOjt = $this->enrolled('On-OJT Intern');
        $pending = $this->enrolled('Pending Applicant', UserStatus::Pending);
        $partner = $this->partner('Farm Co', self::TAGUM, 5);
        $this->deploy($finished, $partner, DeploymentStatus::Completed);
        $this->deploy($onOjt, $partner);

        $this->as($this->admin);
        $this->getJson('/api/admin/school-years')
            ->assertOk()
            ->assertJsonPath('data.current.label', 'AY 2026–2027')
            ->assertJsonPath('data.current.term.label', 'AY 2026–2027 · 1st Semester')
            ->assertJsonPath('data.next_ay_start', 2027)
            ->assertJsonPath('data.rollover', ['archive' => 2, 'carry' => 1, 'move_pending' => 1]);

        $data = $this->startYear(2027);

        $this->assertSame(['archived' => 2, 'carried' => 1, 'moved_pending' => 1], $data['result']);
        $this->assertSame('AY 2027–2028', $data['current']['label']);
        $this->assertSame(['AY 2027–2028', 'AY 2026–2027'], array_column($data['years'], 'label'));
        $this->assertFalse($this->year2026->fresh()->is_current);

        $this->assertSame(UserStatus::Inactive, $idle->user->fresh()->status);
        $this->assertSame(UserStatus::Inactive, $finished->user->fresh()->status);
        $this->assertSame(UserStatus::Active, $onOjt->user->fresh()->status);
        $this->assertSame(UserStatus::Pending, $pending->user->fresh()->status);
        $new = SchoolYear::current();
        $this->assertSame($new->id, $pending->fresh()->school_year_id);
        $this->assertSame($this->year2026->id, $idle->fresh()->school_year_id); // records keep their year

        // The whole app now says AY 2027–2028; the semester still follows the date.
        $this->getJson('/api/terms')->assertOk()->assertJsonPath('data.current.label', 'AY 2027–2028 · 1st Semester');

        // An archived student can no longer sign in.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $idle->user->email, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been deactivated.');
    }

    public function test_the_new_year_must_come_after_the_current_one(): void
    {
        $this->as($this->admin);
        $this->postJson('/api/admin/school-years', ['ay_start' => 2026])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ay_start' => 'must come after the current one (AY 2026–2027)']);
        $this->postJson('/api/admin/school-years', ['ay_start' => 2025])->assertUnprocessable();
        $this->postJson('/api/admin/school-years', [])->assertUnprocessable()->assertJsonValidationErrors('ay_start');
        $this->assertTrue($this->year2026->fresh()->is_current);

        // Skipping ahead is allowed.
        $this->startYear(2028);
        $this->assertSame(2028, SchoolYear::current()->ay_start);
    }

    public function test_only_the_admin_manages_school_years(): void
    {
        $this->as($this->coordinator);
        $this->getJson('/api/admin/school-years')->assertForbidden();
        $this->postJson('/api/admin/school-years', ['ay_start' => 2027])->assertForbidden();

        $this->as($this->enrolled('Some Student')->user);
        $this->postJson('/api/admin/school-years', ['ay_start' => 2027])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/school-years')->assertUnauthorized();
        $this->assertSame(2026, SchoolYear::current()->ay_start);
    }

    public function test_a_kept_student_is_archived_when_their_placement_ends(): void
    {
        $partner = $this->partner('Farm Co', self::TAGUM, 5);
        $withdrawn = $this->enrolled('Withdrawn Intern');
        $closed = $this->enrolled('Closing Intern');
        $withdrawnPlacement = $this->deploy($withdrawn, $partner);
        $closedPlacement = $this->deploy($closed, $partner);
        $this->startYear(2027);

        $this->patchJson("/api/placements/{$withdrawnPlacement->id}/withdraw")->assertOk();
        $this->assertSame(UserStatus::Inactive, $withdrawn->user->fresh()->status);

        $closedPlacement->update(['status' => DeploymentStatus::Closed]);
        DeploymentClosed::dispatch($closedPlacement);
        $this->assertSame(UserStatus::Inactive, $closed->user->fresh()->status);

        // Reopened: they can sign in again to finish it.
        $closedPlacement->update(['status' => DeploymentStatus::Completed]);
        DeploymentReopened::dispatch($closedPlacement, DeploymentStatusEvent::create([
            'deployment_id' => $closedPlacement->id, 'occurred_at' => now(), 'type' => DeploymentStatusEvent::REOPENED,
            'trigger' => 'reopen', 'actor_id' => $this->admin->id, 'snapshot' => [], 'reason' => 'Hours typo',
        ]));
        $this->assertSame(UserStatus::Active, $closed->user->fresh()->status);
    }

    public function test_a_current_year_students_placement_ending_does_not_archive_them(): void
    {
        $partner = $this->partner('Farm Co', self::TAGUM, 5);
        $student = $this->enrolled('This Year Intern');
        $placement = $this->deploy($student, $partner);

        $this->as($this->admin);
        $this->patchJson("/api/placements/{$placement->id}/withdraw")->assertOk();
        $this->assertSame(UserStatus::Active, $student->user->fresh()->status);
    }

    public function test_only_the_current_years_students_are_placed_and_new_registrations_join_it(): void
    {
        $partner = $this->partner('Farm Co', self::TAGUM, 5);
        $this->deploy($this->enrolled('Kept Intern'), $partner);
        $this->startYear(2027);
        $newYear = SchoolYear::current();
        $this->enrolled('New Intern', year: $newYear);

        $this->as($this->coordinator);
        $names = collect($this->getJson('/api/recommendations/students')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['New Intern'], $names);

        Notification::fake();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '7.4478', 'lon' => '125.8078']])]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/register/student', [
            'name' => 'Juan Dela Cruz', 'email' => 'juan@student.dnsc.edu.ph',
            'password' => 'student-pass-1', 'password_confirmation' => 'student-pass-1',
            'student_number' => '2027-00001', 'program_id' => $this->bsit->id, 'year_level' => 3,
            'contact_number' => '0917 123 4567', 'address' => 'Purok 3', 'city' => 'Tagum City', 'province' => 'Davao del Norte',
        ])->assertCreated();
        $this->assertSame($newYear->id, User::query()->where('email', 'juan@student.dnsc.edu.ph')->sole()->student->school_year_id);
    }
}
