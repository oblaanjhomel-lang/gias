<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Models\Deployment;
use App\Models\DtrEntry;
use App\Models\IndustryPartner;
use App\Models\Student;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Notifications\DtrDayFlaggedNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Optional daily DTR verification by the hosting partner, on top of the weekly countersignature.
 * "Today" is Tue 17 Nov 2026 (app.timezone is Asia/Manila); deployments start Tue 1 Sep 2026,
 * so week 11 = 10–16 Nov.
 */
class DtrVerificationTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private const FULL_DAY = ['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '17:00'];

    private const AM_ONLY = ['am_in' => '08:00', 'am_out' => '12:00'];

    private Student $student;

    private IndustryPartner $partner;

    private Deployment $deployment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();

        $this->student = $this->student($this->bsit, self::TAGUM, name: 'Juan Intern');
        $this->partner = $this->partner('Host Co', self::TAGUM, 3);
        $this->deployment = $this->deploy($this->student, $this->partner);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    /** @param  array<string, mixed>  $body */
    private function log(string $date, array $body = self::FULL_DAY): TestResponse
    {
        return $this->as($this->student->user)->putJson("/api/student/dtr/{$date}", $body);
    }

    /** @param  list<string>  $dates */
    private function verify(array $dates, ?Deployment $deployment = null): TestResponse
    {
        $id = ($deployment ?? $this->deployment)->id;

        return $this->as($this->partner->user)->postJson("/api/partner/interns/{$id}/dtr/verify", ['dates' => $dates]);
    }

    private function flag(string $date, string $note = 'You left at 3 pm that day.'): TestResponse
    {
        return $this->as($this->partner->user)->postJson("/api/partner/interns/{$this->deployment->id}/dtr/{$date}/flag", ['note' => $note]);
    }

    private function unverify(string $date): TestResponse
    {
        return $this->as($this->partner->user)->deleteJson("/api/partner/interns/{$this->deployment->id}/dtr/{$date}/verification");
    }

    private function week11(): WeeklyReport
    {
        return WeeklyReport::query()->where('deployment_id', $this->deployment->id)->where('week_number', 11)->sole();
    }

    private function submitWeek11(): TestResponse
    {
        $id = $this->week11()->id;
        $this->as($this->student->user)->putJson("/api/student/reports/{$id}", ['tasks' => 'Configured the office network and labelled the patch panel.'])->assertOk();

        return $this->postJson("/api/student/reports/{$id}/submit");
    }

    public function test_a_verified_day_is_locked_for_the_student_until_the_partner_undoes_it(): void
    {
        $this->log('2026-11-10');
        $this->log('2026-11-11');

        $this->verify(['2026-11-10', '2026-11-11'])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.verification', 'verified')
            ->assertJsonPath('data.0.verified_at', now()->toIso8601String());
        $this->assertSame($this->partner->user_id, DtrEntry::whereDate('log_date', '2026-11-10')->sole()->verified_by);

        $this->log('2026-11-10', self::AM_ONLY)->assertStatus(409)->assertJsonPath('message', fn (string $m) => str_contains($m, 'Your supervisor verified 10 Nov 2026'));
        $this->deleteJson('/api/student/dtr/2026-11-11')->assertStatus(409);
        $this->getJson('/api/student/dtr?week=11')
            ->assertJsonPath('meta.editable', true) // the week itself is still open
            ->assertJsonPath('data.0.editable', false)
            ->assertJsonPath('data.0.verification', 'verified');
        $this->log('2026-11-12')->assertCreated(); // other days of the week stay open

        // Verifying again keeps the first verification.
        $this->travel(1)->hours();
        $this->verify(['2026-11-10'])->assertOk()->assertJsonPath('data.0.verified_at', now()->subHour()->toIso8601String());

        $this->unverify('2026-11-10')->assertOk()->assertJsonPath('data.verification', 'pending')->assertJsonPath('data.verified_at', null);
        $this->log('2026-11-10', self::AM_ONLY)->assertOk()->assertJsonPath('data.editable', true);
        $this->assertEquals(20, $this->week11()->total_hours);
    }

    public function test_a_flagged_day_blocks_submitting_until_the_student_fixes_it(): void
    {
        $this->log('2026-11-10');
        $this->log('2026-11-11');
        $this->verify(['2026-11-11']);

        // Flagging removes a verification and shows the note to the student.
        $this->flag('2026-11-11', 'You left at 3 pm that day.')
            ->assertOk()
            ->assertJsonPath('data.verification', 'flagged')
            ->assertJsonPath('data.flag_note', 'You left at 3 pm that day.')
            ->assertJsonPath('data.verified_at', null);
        $this->as($this->student->user)->getJson('/api/student/dtr?week=11')
            ->assertJsonPath('data.1.verification', 'flagged')
            ->assertJsonPath('data.1.flag_note', 'You left at 3 pm that day.')
            ->assertJsonPath('data.1.editable', true);

        $this->submitWeek11()->assertUnprocessable()->assertJsonValidationErrors(['dtr' => 'Fix the days your supervisor flagged before submitting: 11 Nov.']);

        // Saving the day clears the flag; then the week can be submitted.
        $this->log('2026-11-11', ['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '15:00'])
            ->assertOk()
            ->assertJsonPath('data.verification', 'pending')
            ->assertJsonPath('data.flag_note', null);
        $this->assertNull(DtrEntry::whereDate('log_date', '2026-11-11')->sole()->flagged_by);
        $this->submitWeek11()->assertOk()->assertJsonPath('data.total_hours', 14);
    }

    public function test_the_partner_can_clear_a_flag_by_verifying_the_day(): void
    {
        $this->log('2026-11-10');
        $this->flag('2026-11-10');

        $this->verify(['2026-11-10'])->assertOk()->assertJsonPath('data.0.verification', 'verified')->assertJsonPath('data.0.flag_note', null);
        $this->submitWeek11()->assertOk();
    }

    public function test_flagging_a_day_notifies_the_student_with_the_note_and_a_link_to_that_week(): void
    {
        $this->log('2026-11-11');
        Notification::fake();

        $this->verify(['2026-11-11']);
        $this->unverify('2026-11-11');
        Notification::assertNothingSent();

        $this->flag('2026-11-11', 'You left at 3 pm that day.')->assertOk();
        Notification::assertSentTo($this->student->user, DtrDayFlaggedNotice::class, function (DtrDayFlaggedNotice $notice) {
            return $notice->actionPath === '/student/deployment?tab=dtr&week=11'
                && $notice->category === 'deployment'
                && str_contains($notice->message, 'Host Co flagged your DTR for Wed 11 Nov: “You left at 3 pm that day.”')
                && str_contains($notice->message, 'submit week 11');
        });
        Notification::assertNotSentTo($this->partner->user, DtrDayFlaggedNotice::class);

        // Editing the note notifies again; a rejected flag sends nothing.
        $this->flag('2026-11-11', 'Your PM departure was 3:00, not 5:00.')->assertOk();
        Notification::assertSentToTimes($this->student->user, DtrDayFlaggedNotice::class, 2);
        $this->flag('2026-11-12')->assertNotFound();
        $this->flag('2026-11-11', 'Bad')->assertUnprocessable();
        Notification::assertSentToTimes($this->student->user, DtrDayFlaggedNotice::class, 2);
    }

    public function test_days_in_a_submitted_week_can_still_be_verified_or_flagged_but_a_countersigned_week_is_final(): void
    {
        $this->log('2026-11-10');
        $this->log('2026-11-11');
        $this->submitWeek11()->assertOk();

        $this->verify(['2026-11-10'])->assertOk();
        $this->flag('2026-11-11')->assertOk();
        $this->unverify('2026-11-10')->assertOk();

        $this->as($this->partner->user)->postJson("/api/partner/reports/{$this->week11()->id}/sign")->assertOk();

        // A countersigned week counts as verified, without writing to its days.
        $this->as($this->student->user)->getJson('/api/student/dtr?week=11')
            ->assertJsonPath('data.0.verification', 'verified')
            ->assertJsonPath('data.0.verified_at', null);
        $this->verify(['2026-11-10'])->assertStatus(409)->assertJsonPath('message', 'Week 11 is already countersigned, so its days are verified.');
        $this->unverify('2026-11-10')->assertStatus(409);
        $this->flag('2026-11-10')->assertStatus(409);
    }

    public function test_the_partner_lists_the_open_days_of_their_active_interns(): void
    {
        $other = $this->student($this->bsit, self::TAGUM, name: 'Ana Intern');
        $otherDeployment = $this->deploy($other, $this->partner);
        $elsewhere = $this->deploy($this->student($this->bsit, self::TAGUM), $this->partner('Other Site', self::PANABO, 2));

        $this->log('2026-11-10');
        $this->log('2026-11-11');
        $this->log('2026-11-03'); // week 10, countersigned below: no longer open
        $this->as($other->user)->putJson('/api/student/dtr/2026-11-16', self::AM_ONLY)->assertCreated();
        $this->as($elsewhere->student->user)->putJson('/api/student/dtr/2026-11-16', self::AM_ONLY)->assertCreated();

        $week10 = WeeklyReport::where('deployment_id', $this->deployment->id)->where('week_number', 10)->sole();
        $week10->update(['status' => 'signed', 'tasks' => 'Signed fixture week.', 'signed_by' => $this->partner->user_id, 'signed_at' => now()]);
        $this->verify(['2026-11-10']);
        $this->flag('2026-11-11');

        $this->as($this->partner->user)->getJson('/api/partner/dtr')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta', ['pending' => 1, 'flagged' => 1, 'verified' => 1, 'photo_verified' => 0])
            ->assertJsonPath('data.0.date', '2026-11-10')
            ->assertJsonPath('data.0.deployment_id', $this->deployment->id)
            ->assertJsonPath('data.0.intern', ['name' => 'Juan Intern', 'student_number' => $this->student->student_number])
            ->assertJsonPath('data.2.intern.name', 'Ana Intern');

        $this->getJson("/api/partner/dtr?deployment={$otherDeployment->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.date', '2026-11-16');
        $this->getJson("/api/partner/dtr?deployment={$elsewhere->id}")->assertOk()->assertJsonCount(0, 'data'); // another site matches nothing
        $this->getJson('/api/partner/dtr?deployment=abc')->assertUnprocessable()->assertJsonValidationErrors('deployment');

        // Only active deployments.
        $otherDeployment->update(['status' => DeploymentStatus::Completed]);
        $this->getJson('/api/partner/dtr')->assertJsonCount(2, 'data');
    }

    public function test_only_the_hosting_partner_can_verify_or_flag_and_inputs_are_validated(): void
    {
        $this->log('2026-11-10');
        $base = "/api/partner/interns/{$this->deployment->id}/dtr";

        // Other roles and other sites.
        $this->as($this->student->user)->postJson("{$base}/verify", ['dates' => ['2026-11-10']])->assertForbidden();
        $this->as($this->coordinator)->postJson("{$base}/2026-11-10/flag", ['note' => 'Please check.'])->assertForbidden();
        $this->as($this->coordinator)->getJson('/api/partner/dtr')->assertForbidden();
        $otherSite = $this->partner('Other Site', self::PANABO, 2);
        $this->as($otherSite->user)->postJson("{$base}/verify", ['dates' => ['2026-11-10']])->assertForbidden();
        $this->as($otherSite->user)->postJson("{$base}/2026-11-10/flag", ['note' => 'Please check.'])->assertForbidden();
        $this->as($otherSite->user)->deleteJson("{$base}/2026-11-10/verification")->assertForbidden();
        $this->assertNull(DtrEntry::sole()->verified_at);

        // Validation and missing days.
        $this->verify([])->assertUnprocessable()->assertJsonValidationErrors(['dates' => 'at least one day']);
        $this->verify(['10/11/2026'])->assertUnprocessable()->assertJsonValidationErrors('dates.0');
        $this->verify(['2026-11-10', '2026-11-10'])->assertUnprocessable()->assertJsonValidationErrors('dates.0');
        $this->verify(['2026-11-10', '2026-11-12'])->assertUnprocessable()->assertJsonValidationErrors(['dates' => 'no DTR entry for 12 Nov 2026']);
        $this->assertNull(DtrEntry::sole()->verified_at); // all or nothing
        $this->flag('2026-11-10', '')->assertUnprocessable()->assertJsonValidationErrors(['note' => 'what to fix']);
        $this->flag('2026-11-10', 'Bad')->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->flag('2026-11-12')->assertNotFound();
        $this->unverify('2026-11-12')->assertNotFound();

        // Closed or withdrawn: gone from the partner's account.
        $this->deployment->update(['status' => DeploymentStatus::Closed]);
        $this->verify(['2026-11-10'])->assertNotFound();
        $this->flag('2026-11-10')->assertNotFound();
    }

    public function test_the_coordinator_sees_each_days_verification_and_the_pdf_renders_it(): void
    {
        $this->log('2026-11-10');
        $this->log('2026-11-11');
        $this->log('2026-11-12');
        $this->verify(['2026-11-10']);
        $this->flag('2026-11-11', 'Remarks say holiday but times are logged.');

        $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr?month=2026-11")
            ->assertOk()
            ->assertJsonPath('data.0.verification', 'verified')
            ->assertJsonPath('data.1.verification', 'flagged')
            ->assertJsonPath('data.1.flag_note', 'Remarks say holiday but times are logged.')
            ->assertJsonPath('data.2.verification', 'pending')
            ->assertJsonMissingPath('data.0.intern');

        $this->as($this->partner->user)->getJson("/api/partner/reports/{$this->week11()->id}")
            ->assertOk()
            ->assertJsonPath('data.dtr_entries.0.verification', 'verified');

        $this->get("/api/partner/interns/{$this->deployment->id}/dtr/pdf?month=2026-11")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
