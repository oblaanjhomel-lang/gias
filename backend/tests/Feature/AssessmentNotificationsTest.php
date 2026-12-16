<?php

namespace Tests\Feature;

use App\Enums\AssessmentStatus;
use App\Enums\PlacementMethod;
use App\Models\Skill;
use App\Notifications\AssessmentAttemptResetNotice;
use App\Notifications\AssessmentAvailable;
use App\Notifications\AssessmentReminder;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsAssessmentFixtures;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

class AssessmentNotificationsTest extends TestCase
{
    use BuildsAssessmentFixtures;
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 02:00:00'); // a Tuesday
        $this->setUpFixtures();
        Notification::fake();
    }

    public function test_publishing_notifies_the_programs_students_who_have_no_attempt(): void
    {
        Skill::where('program_id', $this->bsit->id)->where('name', '<>', self::SKILL_CODES['web'])->update(['is_active' => false]);
        $waiting = $this->student($this->bsit, self::TAGUM, name: 'Waiting', ready: false);
        $started = $this->student($this->bsit, self::TAGUM, name: 'Started', ready: false);
        $otherProgram = $this->student($this->bsab, self::TAGUM, name: 'Other Program', ready: false);

        $v1 = $this->skillsTest($this->bsit, ['web' => 10]);
        $this->actingAs($started->user, 'web')->postJson('/api/student/assessment/start')->assertCreated();
        $v1->update(['status' => AssessmentStatus::Archived]);
        $draft = $this->skillsTest($this->bsit, ['web' => 10], status: AssessmentStatus::Draft);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->postJson("/api/assessments/{$draft->id}/publish")->assertOk();

        Notification::assertSentTo($waiting->user, AssessmentAvailable::class, fn ($n) => $n->actionPath === '/student/assessments' && $n->category === 'deadline');
        Notification::assertNotSentTo($started->user, AssessmentAvailable::class);
        Notification::assertNotSentTo($otherProgram->user, AssessmentAvailable::class);
    }

    public function test_a_reset_notifies_the_student_with_the_reason(): void
    {
        $this->skillsTest($this->bsit, ['web' => 2]);
        $student = $this->student($this->bsit, self::TAGUM, ready: false);
        $attemptId = $this->actingAs($student->user, 'web')->postJson('/api/student/assessment/start')->json('data.attempt.id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->coordinator, 'web')->postJson("/api/assessment-attempts/{$attemptId}/reset", ['reason' => 'Wrong test version given'])->assertOk();

        Notification::assertSentTo($student->user, AssessmentAttemptResetNotice::class,
            fn ($n) => $n->meta['reason'] === 'Wrong test version given' && $n->actionPath === '/student/assessments');
    }

    public function test_the_weekly_reminder_goes_to_students_without_a_submitted_attempt_once_per_week(): void
    {
        $this->skillsTest($this->bsit, ['web' => 2]);
        $none = $this->student($this->bsit, self::TAGUM, name: 'Not Started', ready: false);
        $inProgress = $this->student($this->bsit, self::TAGUM, name: 'In Progress', ready: false);
        $submitted = $this->student($this->bsit, self::TAGUM, name: 'Submitted'); // ready
        $this->actingAs($inProgress->user, 'web')->postJson('/api/student/assessment/start')->assertCreated();

        $this->assertSame(2, app(ReminderService::class)->run()['assessment_reminders']);
        Notification::assertSentToTimes($none->user, AssessmentReminder::class, 1);
        Notification::assertSentTo($inProgress->user, AssessmentReminder::class, fn ($n) => $n->actionPath === '/student/assessments' && $n->category === 'deadline');
        Notification::assertNotSentTo($submitted->user, AssessmentReminder::class);

        $this->travel(2)->days(); // same ISO week: deduped per student
        $this->assertSame(0, app(ReminderService::class)->run()['assessment_reminders']);

        $this->travel(6)->days(); // next week
        $this->assertSame(2, app(ReminderService::class)->run()['assessment_reminders']);
    }

    public function test_students_of_a_random_draw_program_get_no_skills_test_notifications(): void
    {
        $this->bsit->update(['placement_method' => PlacementMethod::RandomDraw]);
        Skill::where('program_id', $this->bsit->id)->where('name', '<>', self::SKILL_CODES['web'])->update(['is_active' => false]);
        $student = $this->student($this->bsit, self::TAGUM, ready: false);
        $draft = $this->skillsTest($this->bsit, ['web' => 10], status: AssessmentStatus::Draft);

        $this->actingAs($this->coordinator, 'web')->postJson("/api/assessments/{$draft->id}/publish")->assertOk();

        $this->assertSame(0, app(ReminderService::class)->run()['assessment_reminders']);
        Notification::assertNotSentTo($student->user, AssessmentAvailable::class);
        Notification::assertNotSentTo($student->user, AssessmentReminder::class);
    }
}
