<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\EvaluationStatus;
use App\Enums\UserRole;
use App\Enums\WeeklyReportStatus;
use App\Models\Deployment;
use App\Models\DeploymentStatusEvent;
use App\Models\Evaluation;
use App\Models\IndustryPartner;
use App\Models\Student;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Notifications\DeploymentClosedNotice;
use App\Services\DeploymentClosureService;
use App\Services\WeeklyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\Concerns\CreatesDtrEntries;
use Tests\TestCase;

/**
 * Revision R2: automatic closing (completed + signed hours ≥ required + nothing awaiting
 * signature + FINAL evaluation reviewed), its triggers and log, the close-impact previews,
 * and what changes for each role once a deployment is closed.
 * BSIT needs 100 h here; "today" is 17 Nov 2026 (Asia/Manila).
 */
class DeploymentClosureTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use CreatesDtrEntries;
    use RefreshDatabase;

    private IndustryPartner $host;

    private Student $intern;

    private Deployment $deployment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00');
        $this->setUpFixtures();
        $this->bsit->update(['required_ojt_hours' => 100]);
        $this->host = $this->partner('Host Co', self::TAGUM, 5);
        $this->intern = $this->student($this->bsit, self::TAGUM, name: 'Ivy Intern');
        $this->deployment = Deployment::create([
            'student_id' => $this->intern->id, 'industry_partner_id' => $this->host->id,
            'status' => DeploymentStatus::Completed, 'start_date' => '2026-09-01',
            'completed_at' => now(), 'completed_by' => $this->admin->id,
        ]);
    }

    private function report(int $week, float $hours, WeeklyReportStatus $status = WeeklyReportStatus::Signed): WeeklyReport
    {
        [$start, $end] = WeeklyReportService::periodFor($this->deployment->start_date, $week);

        return $this->withDtr(WeeklyReport::create([
            'deployment_id' => $this->deployment->id, 'week_number' => $week, 'period_start' => $start, 'period_end' => $end,
            'total_hours' => $hours, 'tasks' => 'Routine tasks for the week.',
            'status' => $status, 'submitted_at' => $status === WeeklyReportStatus::Draft ? null : now(),
        ]), $hours);
    }

    private function finalEvaluation(EvaluationStatus $status = EvaluationStatus::Reviewed): Evaluation
    {
        return Evaluation::create([
            'deployment_id' => $this->deployment->id, 'type' => 'final', 'ratings' => ['quality' => 4], 'partner_mean' => 4,
            'status' => $status, 'coordinator_rating' => 4, 'final_rating' => $status === EvaluationStatus::Reviewed ? 4 : null,
        ]);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function deploymentStatus(): DeploymentStatus
    {
        return $this->deployment->refresh()->status;
    }

    // The four conditions

    /** @return array<string, array{string}> */
    public static function missingCondition(): array
    {
        return [
            'not completed yet' => ['status'],
            'signed hours short' => ['hours'],
            'a report awaits signature' => ['pending'],
            'final evaluation not reviewed' => ['final'],
        ];
    }

    #[DataProvider('missingCondition')]
    public function test_it_closes_only_when_all_four_conditions_hold(string $missing): void
    {
        $this->report(1, $missing === 'hours' ? 99.5 : 100);
        if ($missing === 'pending') {
            $this->report(2, 8, WeeklyReportStatus::Submitted);
        }
        $this->finalEvaluation($missing === 'final' ? EvaluationStatus::Submitted : EvaluationStatus::Reviewed);
        if ($missing === 'status') {
            $this->deployment->update(['status' => DeploymentStatus::Active]);
        }
        $service = app(DeploymentClosureService::class);

        $this->assertFalse($service->check($this->deployment, 'deployment_completed', $this->admin));
        $this->assertNotSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $this->assertDatabaseCount('deployment_status_events', 0);
    }

    public function test_check_is_idempotent_and_logs_trigger_actor_and_snapshot(): void
    {
        $this->report(1, 60);
        $this->report(2, 40.25);
        $this->report(3, 5, WeeklyReportStatus::Returned); // only `submitted` blocks closing
        $this->finalEvaluation();
        $service = app(DeploymentClosureService::class);

        $this->assertTrue($service->check($this->deployment, 'evaluation_reviewed', $this->coordinator));
        $this->assertFalse($service->check($this->deployment, 'report_signed', $this->admin));

        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $this->assertNotNull($this->deployment->closed_at);
        $closure = DeploymentStatusEvent::sole();
        $this->assertSame('evaluation_reviewed', $closure->trigger);
        $this->assertSame($this->coordinator->id, $closure->actor_id);
        $this->assertEquals($this->deployment->closed_at, $closure->occurred_at);
        $this->assertEquals(
            ['signed_hours' => 100.25, 'required_hours' => 100, 'pending_reports' => 0, 'final_evaluation_status' => 'reviewed'],
            $closure->snapshot,
        );
    }

    // Each trigger closes when it is the last condition met

    public function test_countersigning_the_last_report_closes_it(): void
    {
        $this->report(1, 96);
        $last = $this->report(2, 4, WeeklyReportStatus::Submitted);
        $this->finalEvaluation();

        $this->as($this->host->user)->postJson("/api/partner/reports/{$last->id}/sign")
            ->assertOk()->assertJsonPath('data.status', 'signed');

        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $closure = DeploymentStatusEvent::sole();
        $this->assertSame('report_signed', $closure->trigger);
        $this->assertSame($this->host->user_id, $closure->actor_id);
        $this->assertSame(100, (int) $closure->snapshot['signed_hours']);
    }

    public function test_returning_the_last_pending_report_closes_it_when_hours_are_already_met(): void
    {
        $this->report(1, 100);
        $extra = $this->report(2, 6, WeeklyReportStatus::Submitted);
        $this->finalEvaluation();

        $this->as($this->host->user)->postJson("/api/partner/reports/{$extra->id}/return", ['note' => 'Week already covered by your hours.'])
            ->assertOk();

        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $this->assertSame('report_returned', DeploymentStatusEvent::sole()->trigger);
    }

    public function test_return_then_resubmit_then_sign_closes_on_the_signature(): void
    {
        // Completed by an admin while short; the last report needs fixing to reach 100 h.
        $this->report(1, 90);
        $fix = $this->report(2, 6, WeeklyReportStatus::Submitted);
        $this->finalEvaluation();

        $this->as($this->host->user)->postJson("/api/partner/reports/{$fix->id}/return", ['note' => 'Please log Friday too.'])->assertOk();
        $this->assertSame(DeploymentStatus::Completed, $this->deploymentStatus()); // 90 h: still short

        // A returned week can still be corrected (DTR and report) and resubmitted on a COMPLETED deployment...
        $this->as($this->intern->user)->putJson('/api/student/dtr/2026-09-11', ['am_in' => '08:00', 'am_out' => '12:00'])->assertCreated();
        $this->putJson("/api/student/reports/{$fix->id}", ['tasks' => 'Routine tasks for the week, with Friday.', 'learnings' => null])
            ->assertOk()->assertJsonPath('data.total_hours', 10);
        $this->postJson("/api/student/reports/{$fix->id}/submit")->assertOk();
        // ...but no new report (or DTR day in another week) can be started on it.
        $this->postJson('/api/student/reports', ['week_number' => 3, 'tasks' => 'Trying to add another week.'])
            ->assertUnprocessable()->assertJsonValidationErrors('deployment');
        $this->putJson('/api/student/dtr/2026-09-15', ['am_in' => '08:00', 'am_out' => '12:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('deployment');

        $this->as($this->host->user)->postJson("/api/partner/reports/{$fix->id}/sign")->assertOk();

        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $this->assertSame('report_signed', DeploymentStatusEvent::sole()->trigger);
        $this->assertDatabaseCount('weekly_reports', 2);
    }

    public function test_reviewing_the_final_evaluation_closes_it(): void
    {
        $this->report(1, 100);
        $final = $this->finalEvaluation(EvaluationStatus::Submitted);

        $this->as($this->coordinator)->postJson("/api/evaluations/{$final->id}/review")
            ->assertOk()->assertJsonPath('data.status', 'reviewed');

        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());
        $closure = DeploymentStatusEvent::sole();
        $this->assertSame('evaluation_reviewed', $closure->trigger);
        $this->assertSame($this->coordinator->id, $closure->actor_id);
    }

    public function test_reviewing_a_midterm_never_closes_it(): void
    {
        $this->report(1, 100);
        $this->finalEvaluation(EvaluationStatus::Submitted);
        $midterm = Evaluation::create([
            'deployment_id' => $this->deployment->id, 'type' => 'midterm', 'ratings' => ['quality' => 4], 'partner_mean' => 4,
            'status' => EvaluationStatus::Submitted, 'coordinator_rating' => 4,
        ]);

        $this->as($this->coordinator)->postJson("/api/evaluations/{$midterm->id}/review")->assertOk();

        $this->assertSame(DeploymentStatus::Completed, $this->deploymentStatus());
    }

    public function test_marking_it_completed_closes_it_unless_a_report_awaits_signature(): void
    {
        $this->deployment->update(['status' => DeploymentStatus::Active, 'completed_at' => null, 'completed_by' => null]);
        $this->report(1, 100);
        $pending = $this->report(2, 8, WeeklyReportStatus::Submitted);
        $this->finalEvaluation();

        $this->as($this->coordinator)->postJson("/api/monitoring/deployments/{$this->deployment->id}/complete")
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertDatabaseCount('deployment_status_events', 0);

        $this->as($this->host->user)->postJson("/api/partner/reports/{$pending->id}/sign")->assertOk();
        $this->assertSame('report_signed', DeploymentStatusEvent::sole()->trigger);
    }

    public function test_marking_it_completed_when_everything_else_is_done_closes_it(): void
    {
        $this->deployment->update(['status' => DeploymentStatus::Active, 'completed_at' => null, 'completed_by' => null]);
        $this->report(1, 100);
        $this->finalEvaluation();

        $this->as($this->coordinator)->postJson("/api/monitoring/deployments/{$this->deployment->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.status_events.0.trigger', 'deployment_completed')
            ->assertJsonPath('data.status_events.0.actor', $this->coordinator->name);
    }

    // Previews (wouldClose)

    public function test_close_impact_previews_are_correct_and_never_write(): void
    {
        $this->report(1, 96);
        $last = $this->report(2, 4, WeeklyReportStatus::Submitted);
        $final = $this->finalEvaluation(EvaluationStatus::Submitted);
        $snapshot = fn () => [
            $this->deployment->refresh()->status, WeeklyReport::pluck('status', 'id')->all(),
            Evaluation::pluck('status', 'id')->all(), DeploymentStatusEvent::count(),
        ];
        $before = $snapshot();

        // Final not reviewed yet: signing would not close it; reviewing would not either (a report is pending).
        $this->as($this->host->user)->getJson("/api/partner/reports/{$last->id}/close-impact")
            ->assertOk()
            ->assertExactJson(['data' => ['would_close' => false, 'would_close_on_return' => false, 'intern_name' => 'Ivy Intern']]);
        $this->as($this->coordinator)->getJson("/api/evaluations/{$final->id}/close-impact")
            ->assertOk()->assertExactJson(['data' => ['would_close' => false]]);

        $final->update(['status' => EvaluationStatus::Reviewed]);
        $this->as($this->host->user)->getJson("/api/partner/reports/{$last->id}/close-impact")
            ->assertJsonPath('data.would_close', true)
            ->assertJsonPath('data.would_close_on_return', false); // 96 h without it

        // Monitoring: completing an already completed deployment is not a pending action.
        $this->as($this->coordinator)->getJson("/api/monitoring/deployments/{$this->deployment->id}/close-impact")
            ->assertOk()->assertExactJson(['data' => ['would_close' => false]]);
        $last->update(['status' => WeeklyReportStatus::Signed]);
        $this->deployment->update(['status' => DeploymentStatus::Active]);
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/close-impact")->assertJsonPath('data.would_close', true);

        $this->assertSame(0, DeploymentStatusEvent::count());
        $last->update(['status' => WeeklyReportStatus::Submitted]);
        $final->update(['status' => EvaluationStatus::Submitted]);
        $this->deployment->update(['status' => DeploymentStatus::Completed]);
        $this->assertEquals($before, $snapshot());

        $service = app(DeploymentClosureService::class);
        $this->assertFalse($service->wouldClose($this->deployment, 'sign_report:999999'));
        $final->update(['status' => EvaluationStatus::Submitted]);
        $last->update(['status' => WeeklyReportStatus::Signed]);
        $this->assertTrue($service->wouldClose($this->deployment, "review_final:{$final->id}"));
        $this->assertSame(DeploymentStatus::Completed, $this->deploymentStatus());
    }

    public function test_close_impact_uses_the_scope_of_the_action_it_previews(): void
    {
        $report = $this->report(1, 4, WeeklyReportStatus::Submitted);
        $final = $this->finalEvaluation(EvaluationStatus::Submitted);
        $otherSite = $this->partner('Other Site', self::PANABO, 2);
        $otherCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);

        $this->as($otherSite->user)->getJson("/api/partner/reports/{$report->id}/close-impact")->assertForbidden();
        $this->as($otherCoordinator)->getJson("/api/evaluations/{$final->id}/close-impact")->assertForbidden();
        $this->getJson("/api/monitoring/deployments/{$this->deployment->id}/close-impact")->assertForbidden();
        $this->as($this->intern->user)->getJson("/api/evaluations/{$final->id}/close-impact")->assertForbidden(); // role
    }

    // After close

    private function closeIt(): WeeklyReport
    {
        $this->report(1, 100);
        $returned = $this->report(2, 3, WeeklyReportStatus::Returned);
        $this->finalEvaluation();
        app(DeploymentClosureService::class)->check($this->deployment, 'deployment_completed', $this->coordinator);
        $this->assertSame(DeploymentStatus::Closed, $this->deploymentStatus());

        return $returned;
    }

    public function test_the_partner_loses_access_but_everyone_else_keeps_it(): void
    {
        $returned = $this->closeIt();
        $signed = WeeklyReport::where('status', 'signed')->sole();
        $d = $this->deployment->id;

        $this->as($this->host->user);
        $this->getJson('/api/partner/interns')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/partner/reports?status=signed')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.counts', ['submitted' => 0, 'signed' => 0, 'returned' => 0]);
        $this->getJson('/api/partner/evaluations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/partner/reports/{$signed->id}")->assertForbidden();
        $this->getJson("/api/partner/reports/{$signed->id}/close-impact")->assertForbidden();
        $this->postJson("/api/partner/reports/{$returned->id}/sign")->assertForbidden();
        $this->getJson("/api/partner/evaluations/{$d}/final")->assertForbidden();
        $this->putJson("/api/partner/evaluations/{$d}/final", ['ratings' => ['quality' => 5]])->assertForbidden();
        $this->assertStringNotContainsString('Ivy Intern', $this->getJson('/api/dashboard')->assertOk()->getContent());

        foreach ([$this->coordinator, $this->admin] as $viewer) {
            $this->as($viewer)->getJson("/api/monitoring/deployments/{$d}")
                ->assertOk()
                ->assertJsonPath('data.status', 'closed')
                ->assertJsonPath('data.progress.status', 'closed')
                ->assertJsonPath('data.status_events.0.trigger', 'deployment_completed')
                ->assertJsonPath('data.status_events.0.actor', $this->coordinator->name)
                ->assertJsonPath('data.status_events.0.snapshot.pending_reports', 0)
                ->assertJsonCount(2, 'data.reports');
            $this->getJson('/api/evaluations?type=final')->assertOk()->assertJsonPath('data.0.deployment_id', $d)->assertJsonPath('data.0.deployment_status', 'closed');
        }

        $this->as($this->intern->user)->getJson('/api/student/deployment')
            ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonCount(2, 'data.reports');
        $this->getJson('/api/student/evaluations')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_reports_and_evaluations_are_locked_once_closed(): void
    {
        $returned = $this->closeIt();
        $final = Evaluation::sole();
        $closed = ['deployment' => 'This deployment is closed.'];

        $this->as($this->intern->user);
        $this->putJson("/api/student/reports/{$returned->id}", ['tasks' => 'Trying to fix it after closing.'])
            ->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->postJson("/api/student/reports/{$returned->id}/submit")->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->deleteJson("/api/student/reports/{$returned->id}")->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->postJson('/api/student/reports', ['week_number' => 3, 'tasks' => 'A brand new week of tasks.'])
            ->assertUnprocessable()->assertJsonValidationErrors('deployment');
        // Revision R5: the returned week's DTR is closed too.
        $day = $returned->period_start->toDateString();
        $this->putJson("/api/student/dtr/{$day}", ['am_in' => '08:00', 'am_out' => '12:00'])
            ->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->deleteJson("/api/student/dtr/{$day}")->assertUnprocessable()->assertJsonValidationErrors($closed);

        $this->as($this->coordinator);
        $this->postJson("/api/evaluations/{$final->id}/reopen")->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->postJson("/api/evaluations/{$final->id}/return", ['note' => 'Please re-check the ratings.'])
            ->assertUnprocessable()->assertJsonValidationErrors($closed);
        $this->putJson("/api/evaluations/{$final->id}/coordinator-rating", ['rating' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors($closed);

        $this->assertSame(EvaluationStatus::Reviewed, $final->refresh()->status);
        $this->assertSame(WeeklyReportStatus::Returned, $returned->refresh()->status);
    }

    public function test_monitoring_filters_and_counts_closed_deployments(): void
    {
        $this->closeIt();
        $completed = $this->deploy($this->student($this->bsit, self::TAGUM, name: 'Cara Done'), $this->host, DeploymentStatus::Completed);

        $this->as($this->admin);
        $this->assertSame([$this->deployment->id], array_column($this->getJson('/api/monitoring/deployments?filter=closed')->assertOk()->json('data'), 'id'));
        $this->assertSame([$completed->id], array_column($this->getJson('/api/monitoring/deployments?filter=completed')->json('data'), 'id'));
        $this->getJson('/api/monitoring/summary')->assertJsonPath('data.closed', 1)->assertJsonPath('data.completed', 1);
        $this->getJson('/api/monitoring/deployments?filter=nope')->assertUnprocessable();
    }

    // Notifications

    public function test_closing_notifies_the_student_coordinator_and_partner(): void
    {
        Notification::fake();
        $this->deployment->update(['status' => DeploymentStatus::Active, 'completed_at' => null, 'completed_by' => null]);
        $this->report(1, 100);
        $this->finalEvaluation();

        $this->as($this->admin)->postJson("/api/monitoring/deployments/{$this->deployment->id}/complete")
            ->assertJsonPath('data.status', 'closed');

        Notification::assertSentTo($this->intern->user, DeploymentClosedNotice::class, fn ($n) => $n->category === 'deployment'
            && $n->message === 'Your OJT at Host Co is complete and closed. Your records stay available to you.');
        Notification::assertSentTo($this->coordinator, DeploymentClosedNotice::class, fn ($n) => $n->category === 'deployment'
            && $n->message === 'Ivy Intern’s deployment at Host Co closed automatically.');
        Notification::assertSentTo($this->host->user, DeploymentClosedNotice::class, fn ($n) => $n->category === 'deployment'
            && $n->message === 'Ivy Intern’s OJT is complete. Their records are no longer available in your account.');
        Notification::assertNotSentTo($this->admin, DeploymentClosedNotice::class);
    }

    public function test_the_person_whose_action_closed_it_is_not_notified(): void
    {
        Notification::fake();
        $this->report(1, 96);
        $last = $this->report(2, 4, WeeklyReportStatus::Submitted);
        $this->finalEvaluation();

        $this->as($this->host->user)->postJson("/api/partner/reports/{$last->id}/sign")->assertOk();

        Notification::assertSentTo($this->intern->user, DeploymentClosedNotice::class);
        Notification::assertSentTo($this->coordinator, DeploymentClosedNotice::class);
        Notification::assertNotSentTo($this->host->user, DeploymentClosedNotice::class);
    }
}
