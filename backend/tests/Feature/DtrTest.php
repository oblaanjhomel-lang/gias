<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\EvaluationStatus;
use App\Enums\EvaluationType;
use App\Enums\UserRole;
use App\Enums\WeeklyReportStatus;
use App\Models\Deployment;
use App\Models\DtrEntry;
use App\Models\Evaluation;
use App\Models\IndustryPartner;
use App\Models\Student;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\EvaluationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Revision R5: the Daily Time Record. "Today" is Tue 17 Nov 2026 (Asia/Manila); deployments
 * start Tue 1 Sep 2026, so week 1 = 1–7 Sep, week 2 = 8–14 Sep and week 12 = 17–23 Nov.
 */
class DtrTest extends TestCase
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
        $this->travelTo('2026-11-17 02:00:00'); // app.timezone is Asia/Manila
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

    private function asStudent(): static
    {
        return $this->as($this->student->user);
    }

    /** @param  array<string, mixed>  $body */
    private function log(string $date, array $body = self::FULL_DAY): TestResponse
    {
        return $this->putJson("/api/student/dtr/{$date}", $body);
    }

    private function week(int $number): WeeklyReport
    {
        return WeeklyReport::query()->where('deployment_id', $this->deployment->id)->where('week_number', $number)->sole();
    }

    private function writeTasksAndSubmit(int $week): int
    {
        $id = $this->postJson('/api/student/reports', [
            'week_number' => $week, 'tasks' => 'Set up the network printers and documented the IP plan.',
        ])->assertSuccessful()->json('data.id');
        $this->postJson("/api/student/reports/{$id}/submit")->assertOk();

        return $id;
    }

    // Validation

    public function test_pairs_must_be_complete_and_in_order_and_a_zero_minute_break_is_allowed(): void
    {
        $this->asStudent();

        $this->log('2026-11-16', ['am_in' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors(['am_out' => 'both morning times']);
        $this->log('2026-11-16', ['pm_out' => '17:00'])->assertUnprocessable()->assertJsonValidationErrors(['pm_in' => 'both afternoon times']);
        $this->log('2026-11-16', ['remarks' => 'Nothing else'])->assertUnprocessable()->assertJsonValidationErrors(['am_in' => 'morning or the afternoon']);
        $this->log('2026-11-16', ['am_in' => '12:00', 'am_out' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors(['am_out' => 'after morning arrival']);
        $this->log('2026-11-16', ['am_in' => '08:00', 'am_out' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors('am_out');
        $this->log('2026-11-16', ['am_in' => '08:00', 'am_out' => '12:30', 'pm_in' => '12:00', 'pm_out' => '17:00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['pm_in' => 'before morning departure']);
        $this->log('2026-11-16', ['pm_in' => '17:00', 'pm_out' => '13:00'])->assertUnprocessable()->assertJsonValidationErrors('pm_out');
        $this->log('2026-11-16', ['am_in' => '8am', 'am_out' => '12:00'])->assertUnprocessable()->assertJsonValidationErrors(['am_in' => 'like 08:00']);
        $this->log('2026-11-16', self::AM_ONLY + ['remarks' => str_repeat('x', 256)])->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $this->assertSame(0, DtrEntry::count());

        // am_out = pm_in: a zero-minute break.
        $this->log('2026-11-16', ['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '12:00', 'pm_out' => '17:00'])
            ->assertCreated()->assertJsonPath('data.minutes', 540);
        // Either pair on its own.
        $this->log('2026-11-13', ['pm_in' => '13:00', 'pm_out' => '17:30'])
            ->assertCreated()
            ->assertJsonPath('data.am_in', null)
            ->assertJsonPath('data.pm_out', '17:30')
            ->assertJsonPath('data.hours', 4.5);
    }

    public function test_minutes_are_computed_by_the_server_and_capped_at_twelve_hours(): void
    {
        $this->asStudent();

        $this->log('2026-11-16', self::FULL_DAY + ['minutes' => 999, 'late_entry' => true, 'remarks' => '  Field work at client site '])
            ->assertCreated()
            ->assertJsonPath('data.minutes', 480)
            ->assertJsonPath('data.hours', 8)
            ->assertJsonPath('data.late_entry', false)
            ->assertJsonPath('data.remarks', 'Field work at client site')
            ->assertJsonPath('data.date', '2026-11-16')
            ->assertJsonPath('data.weekday', 'Mon');

        $this->log('2026-11-16', ['am_in' => '06:00', 'am_out' => '12:00', 'pm_in' => '12:00', 'pm_out' => '18:01'])
            ->assertUnprocessable()->assertJsonValidationErrors(['minutes' => 'at most 12 hours (this one has 12.02)']);
        $this->assertSame(480, DtrEntry::sole()->minutes);

        $this->log('2026-11-16', ['am_in' => '06:00', 'am_out' => '12:00', 'pm_in' => '12:00', 'pm_out' => '18:00'])
            ->assertOk()->assertJsonPath('data.minutes', 720);
    }

    public function test_dates_must_fall_within_the_deployment_and_each_date_has_one_entry(): void
    {
        $this->asStudent();

        $this->log('2026-11-18')->assertUnprocessable()->assertJsonValidationErrors(['date' => 'hasn’t happened yet']);
        $this->log('2026-08-31')->assertUnprocessable()->assertJsonValidationErrors(['date' => 'started on 1 Sep 2026']);
        $this->putJson('/api/student/dtr/yesterday', self::FULL_DAY)->assertNotFound();
        $this->log('2026-11-17')->assertCreated(); // today

        $this->log('2026-11-17', self::AM_ONLY + ['remarks' => 'Half day'])
            ->assertOk()
            ->assertJsonPath('data.minutes', 240)
            ->assertJsonPath('data.pm_in', null)
            ->assertJsonPath('data.remarks', 'Half day');
        $this->assertSame(1, DtrEntry::count());
    }

    // Weeks and totals

    public function test_an_entry_goes_to_its_weeks_report_which_is_created_as_a_draft(): void
    {
        $this->asStudent();
        $this->log('2026-09-03')->assertJsonPath('data.week_number', 1);
        $this->log('2026-09-07')->assertJsonPath('data.week_number', 1); // Monday: still week 1
        $this->log('2026-09-08')->assertJsonPath('data.week_number', 2);

        $week1 = $this->week(1);
        $this->assertSame(WeeklyReportStatus::Draft, $week1->status);
        $this->assertSame(['2026-09-01', '2026-09-07'], [$week1->period_start->toDateString(), $week1->period_end->toDateString()]);
        $this->assertNull($week1->tasks);
        $this->assertEquals(16, $week1->total_hours);
        $this->assertEquals(8, $this->week(2)->total_hours);
        $this->assertSame(2, WeeklyReport::count());

        $this->getJson('/api/student/dtr?week=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-09-03')
            ->assertJsonPath('data.0.editable', true)
            ->assertJsonPath('meta.week', ['week_number' => 1, 'period_start' => '2026-09-01', 'period_end' => '2026-09-07'])
            ->assertJsonPath('meta.report.status', 'draft')
            ->assertJsonPath('meta.report.total_hours', 16)
            ->assertJsonPath('meta.editable', true)
            ->assertJsonPath('meta.today', '2026-11-17')
            ->assertJsonPath('meta.start_date', '2026-09-01');
        $this->getJson('/api/student/dtr?week=3')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.report', null)->assertJsonPath('meta.editable', true);

        $this->getJson('/api/student/dtr?month=2026-09')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.month', '2026-09')
            ->assertJsonPath('meta.days_logged', 3)
            ->assertJsonPath('meta.total_hours', 24)
            ->assertJsonPath('meta.late_entries', 3);

        $this->getJson('/api/student/dtr')->assertUnprocessable()->assertJsonValidationErrors(['week', 'month']);
        $this->getJson('/api/student/dtr?week=1&month=2026-09')->assertUnprocessable();
        $this->getJson('/api/student/dtr?month=2026-9')->assertUnprocessable()->assertJsonValidationErrors(['month' => 'like 2026-11']);
    }

    public function test_total_hours_follow_every_entry_change_and_are_recomputed_on_submit_and_sign(): void
    {
        $this->asStudent();
        $id = $this->postJson('/api/student/reports', ['week_number' => 2, 'tasks' => 'Encoded survey data and cleaned duplicates.'])
            ->assertCreated()->assertJsonPath('data.total_hours', 0)->json('data.id');
        $this->postJson("/api/student/reports/{$id}/submit")
            ->assertUnprocessable()->assertJsonValidationErrors(['dtr' => 'at least one DTR entry']);

        $this->log('2026-09-08');
        $this->log('2026-09-09');
        $this->assertEquals(16, $this->week(2)->total_hours);
        $this->log('2026-09-09', self::AM_ONLY)->assertOk();
        $this->assertEquals(12, $this->week(2)->total_hours);
        $this->deleteJson('/api/student/dtr/2026-09-08')->assertNoContent();
        $this->assertEquals(4, $this->week(2)->total_hours);
        $this->deleteJson('/api/student/dtr/2026-09-08')->assertNotFound();

        WeeklyReport::whereKey($id)->update(['total_hours' => 99]); // never trusted: recomputed on submit
        $this->postJson("/api/student/reports/{$id}/submit")->assertOk()->assertJsonPath('data.total_hours', 4);

        WeeklyReport::whereKey($id)->update(['total_hours' => 77]); // ...and on sign
        $this->as($this->partner->user)->postJson("/api/partner/reports/{$id}/sign")->assertOk()->assertJsonPath('data.total_hours', 4);
    }

    public function test_a_week_created_by_the_dtr_needs_tasks_before_it_can_be_submitted(): void
    {
        $this->asStudent()->log('2026-09-15');
        $id = $this->week(3)->id;

        $this->postJson("/api/student/reports/{$id}/submit")->assertUnprocessable()->assertJsonValidationErrors(['tasks' => 'at least 20 characters']);
        $this->putJson("/api/student/reports/{$id}", ['tasks' => 'Joined site visits and drafted the trip report.'])->assertOk();
        $this->postJson("/api/student/reports/{$id}/submit")->assertOk()->assertJsonPath('data.total_hours', 8);
    }

    // Locking

    public function test_a_submitted_or_signed_week_is_locked_and_opens_again_when_returned(): void
    {
        $this->asStudent()->log('2026-09-01');
        $id = $this->writeTasksAndSubmit(1);

        $this->log('2026-09-01', self::AM_ONLY)->assertStatus(409)->assertJsonPath('message', 'Week 1 is submitted, so its DTR is locked. It can change again only if it’s returned to you.');
        $this->log('2026-09-02')->assertStatus(409); // another day of the same week
        $this->deleteJson('/api/student/dtr/2026-09-01')->assertStatus(409);
        $this->getJson('/api/student/dtr?week=1')->assertJsonPath('meta.editable', false)->assertJsonPath('data.0.editable', false);
        $this->log('2026-09-08')->assertCreated(); // other weeks are unaffected

        $this->as($this->partner->user)->postJson("/api/partner/reports/{$id}/return", ['note' => 'Please log Wednesday too.'])->assertOk();
        $this->asStudent()->getJson('/api/student/dtr?week=1')->assertJsonPath('meta.editable', true)->assertJsonPath('data.0.editable', true);
        $this->log('2026-09-02')->assertCreated();
        $this->deleteJson('/api/student/dtr/2026-09-01')->assertNoContent();
        $this->postJson("/api/student/reports/{$id}/submit")->assertOk()->assertJsonPath('data.total_hours', 8);

        $this->as($this->partner->user)->postJson("/api/partner/reports/{$id}/sign")->assertOk();
        $this->asStudent()->log('2026-09-02', self::AM_ONLY)->assertStatus(409)->assertJsonPath('message', fn (string $m) => str_contains($m, 'signed'));
        $this->deleteJson('/api/student/dtr/2026-09-02')->assertStatus(409);
        $this->assertEquals(8, WeeklyReport::find($id)->total_hours);
    }

    public function test_late_entry_is_flagged_after_three_days_but_never_blocked(): void
    {
        $this->asStudent();

        $this->log('2026-11-14')->assertCreated()->assertJsonPath('data.late_entry', false); // exactly 3 days
        $this->log('2026-11-13')->assertCreated()->assertJsonPath('data.late_entry', true);  // 4 days
        $this->log('2026-09-01')->assertCreated()->assertJsonPath('data.late_entry', true);  // long ago: still accepted

        // The flag records when the day was first logged; later edits keep it.
        $this->travel(5)->days();
        $this->log('2026-11-14', self::AM_ONLY)->assertOk()->assertJsonPath('data.late_entry', false);

        $this->getJson('/api/student/dtr?month=2026-11')->assertJsonPath('meta.late_entries', 1);
    }

    // Scope

    public function test_each_role_reaches_only_the_dtr_it_may_see(): void
    {
        $other = $this->student($this->bsit, self::TAGUM, name: 'Other Intern');
        $otherDeployment = $this->deploy($other, $this->partner);

        // Students: their own deployment only, by construction (no id in the URL).
        $this->asStudent()->log('2026-09-01');
        $this->as($other->user)->log('2026-09-01', self::AM_ONLY)->assertCreated();
        $this->getJson('/api/student/dtr?month=2026-09')->assertJsonCount(1, 'data')->assertJsonPath('data.0.minutes', 240);
        $this->assertSame(480, DtrEntry::where('deployment_id', $this->deployment->id)->sole()->minutes);
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr")->assertForbidden();
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr/pdf")->assertForbidden();
        $this->getJson("/api/partner/interns/{$this->deployment->id}/dtr/pdf")->assertForbidden();

        $neverPlaced = $this->student($this->bsit, self::TAGUM);
        $this->as($neverPlaced->user)->log('2026-11-16')->assertUnprocessable()->assertJsonValidationErrors('deployment');
        $this->getJson('/api/student/dtr?week=1')->assertNotFound();

        // Partners: interns at their own site, while active or completed.
        $otherSite = $this->partner('Other Site', self::PANABO, 2);
        $this->as($otherSite->user)->getJson("/api/partner/interns/{$this->deployment->id}/dtr/pdf")->assertForbidden();
        $this->getJson("/api/partner/reports/{$this->week(1)->id}")->assertForbidden();
        $this->as($this->partner->user)->get("/api/partner/interns/{$this->deployment->id}/dtr/pdf?month=2026-09")->assertOk();
        $this->getJson('/api/partner/interns/999999/dtr/pdf')->assertNotFound();

        $otherDeployment->update(['status' => DeploymentStatus::Closed]);
        $this->getJson("/api/partner/interns/{$otherDeployment->id}/dtr/pdf")->assertNotFound();
        $otherDeployment->update(['status' => DeploymentStatus::Withdrawn]);
        $this->getJson("/api/partner/interns/{$otherDeployment->id}/dtr/pdf")->assertNotFound();

        // Coordinators: own program only; admins: all.
        $bsabCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
        $this->as($bsabCoordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr")->assertForbidden();
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr/pdf")->assertForbidden();
        $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr?month=2026-09")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.editable', false)->assertJsonPath('meta.days_logged', 1);
        $this->as($this->admin)->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr?month=2026-09")->assertOk();
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr?week=1")->assertUnprocessable(); // month only
    }

    public function test_the_pdf_endpoints_return_a_monthly_pdf(): void
    {
        $this->asStudent()->log('2026-09-01', self::FULL_DAY + ['remarks' => 'First day']);
        $this->log('2026-09-02');
        $this->writeTasksAndSubmit(1);
        $this->as($this->partner->user)->postJson("/api/partner/reports/{$this->week(1)->id}/sign")->assertOk();

        $number = $this->student->student_number;
        foreach ([
            [$this->student->user, '/api/student/dtr/pdf?month=2026-09'],
            [$this->partner->user, "/api/partner/interns/{$this->deployment->id}/dtr/pdf?month=2026-09"],
            [$this->coordinator, "/api/monitoring/deployments/{$this->deployment->id}/dtr/pdf?month=2026-09"],
            [$this->admin, "/api/monitoring/deployments/{$this->deployment->id}/dtr/pdf?month=2026-09"],
        ] as [$user, $url]) {
            $response = $this->as($user)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString("dtr-{$number}-2026-09.pdf", $response->headers->get('content-disposition'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        // Default month: the current one.
        $current = $this->as($this->student->user)->get('/api/student/dtr/pdf')->assertOk();
        $this->assertStringContainsString("dtr-{$number}-2026-11.pdf", $current->headers->get('content-disposition'));
        $this->getJson('/api/student/dtr/pdf?month=Sept')->assertUnprocessable()->assertJsonValidationErrors('month');
    }

    // Hours still drive progress, closing (R2) and evaluation thresholds (Module 7)

    public function test_progress_closing_and_evaluation_thresholds_use_the_dtr_hours(): void
    {
        $this->bsit->update(['required_ojt_hours' => 20]);
        $this->asStudent()->log('2026-09-01');
        $this->log('2026-09-02');
        $this->log('2026-09-03', self::AM_ONLY); // 8 + 8 + 4 = 20 h
        $id = $this->writeTasksAndSubmit(1);

        $evaluations = app(EvaluationService::class);
        $this->assertFalse($evaluations->openState($this->deployment->fresh(), EvaluationType::Final)['open']); // pending hours don't count
        $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}")
            ->assertJsonPath('data.progress.signed_hours', 0)
            ->assertJsonPath('data.progress.pending_hours', 20);

        // The partner reviews the week's DTR and countersigns it.
        $this->as($this->partner->user)->getJson("/api/partner/reports/{$id}")
            ->assertOk()
            ->assertJsonCount(3, 'data.dtr_entries')
            ->assertJsonPath('data.dtr_entries.2.am_out', '12:00')
            ->assertJsonPath('data.dtr_entries.2.pm_in', null)
            ->assertJsonPath('data.dtr_entries.0.late_entry', true)
            ->assertJsonPath('data.total_hours', 20);
        $this->postJson("/api/partner/reports/{$id}/sign")->assertOk();

        $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}")
            ->assertJsonPath('data.progress.signed_hours', 20)
            ->assertJsonPath('data.progress.percent', 100);
        $this->assertTrue($evaluations->openState($this->deployment->fresh(), EvaluationType::Midterm)['open']);
        $this->assertTrue($evaluations->openState($this->deployment->fresh(), EvaluationType::Final)['open']);

        // R2: completing with the hours met and the final reviewed closes it automatically.
        Evaluation::create([
            'deployment_id' => $this->deployment->id, 'type' => 'final', 'ratings' => ['quality' => 4], 'partner_mean' => 4,
            'status' => EvaluationStatus::Reviewed, 'coordinator_rating' => 4, 'final_rating' => 4,
        ]);
        $this->postJson("/api/monitoring/deployments/{$this->deployment->id}/complete")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->as($this->partner->user)->getJson("/api/partner/interns/{$this->deployment->id}/dtr/pdf")->assertNotFound();
        $this->as($this->student->user)->log('2026-09-04')->assertUnprocessable()->assertJsonValidationErrors(['deployment' => 'closed']);
        $this->getJson('/api/student/dtr?week=1')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.editable', false);
    }

    public function test_no_response_contains_a_daily_hours_key(): void
    {
        $this->asStudent()->log('2026-09-01');
        $id = $this->writeTasksAndSubmit(1);

        $responses = [
            $this->getJson('/api/student/deployment'),
            $this->getJson('/api/student/dtr?week=1'),
            $this->getJson('/api/student/dtr?month=2026-09'),
            $this->as($this->partner->user)->getJson('/api/partner/reports'),
            $this->getJson("/api/partner/reports/{$id}"),
            $this->getJson('/api/partner/interns'),
            $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}"),
            $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/dtr?month=2026-09"),
        ];

        foreach ($responses as $response) {
            $response->assertOk();
            $this->assertStringNotContainsString('daily_hours', $response->getContent());
        }
    }
}
