<?php

namespace Tests\Feature;

use App\Enums\DeploymentStatus;
use App\Enums\FaceEnrolmentStatus;
use App\Enums\UserRole;
use App\Models\Deployment;
use App\Models\DtrCheckIn;
use App\Models\DtrEntry;
use App\Models\FaceEnrolment;
use App\Models\IndustryPartner;
use App\Models\Student;
use App\Models\User;
use App\Services\CheckInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRecommendationFixtures;
use Tests\TestCase;

/**
 * Photo check-in for today's DTR slots. "Today" is Tue 17 Nov 2026 (Asia/Manila); the
 * deployment started Tue 1 Sep 2026 at a partner pinned in Tagum. The enrolled face template is
 * all zeros, so a probe of all c gives a known Human similarity (0.2 → 0.8, 0.35 → 0.4).
 */
class CheckInTest extends TestCase
{
    use BuildsRecommendationFixtures;
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Mobile Safari/537.36';

    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    /** About 44 m north of the partner's pin. */
    private const NEAR = [7.4482, 125.8078];

    /** About 330 m north of the partner's pin. */
    private const FAR = [7.4508, 125.8078];

    private Student $student;

    private IndustryPartner $partner;

    private Deployment $deployment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-11-17 08:02:00'); // app.timezone is Asia/Manila
        $this->setUpFixtures();

        $this->student = $this->student($this->bsit, self::TAGUM, name: 'Juan Intern');
        $this->partner = $this->partner('Host Co', self::TAGUM, 3);
        $this->partner->update(['location_confirmed_at' => now()]);
        $this->deployment = $this->deploy($this->student, $this->partner);
        $this->approvedEnrolment($this->student);
    }

    // Helpers

    /** @return list<float> */
    private function template(float $value = 0.0): array
    {
        return array_fill(0, 1024, $value);
    }

    private function approvedEnrolment(Student $student): FaceEnrolment
    {
        return FaceEnrolment::create([
            'student_id' => $student->id,
            'status' => FaceEnrolmentStatus::Approved,
            'embedding' => $this->template(),
            'photo_path' => 'face-enrolments/x.jpg',
            'consent_version' => config('gias.face.consent_version'),
            'consented_at' => now(),
            'reviewed_at' => now(),
        ]);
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

    private function challenge(string $slot, string $userAgent = self::PHONE): TestResponse
    {
        return $this->postJson('/api/student/check-ins/challenge', ['slot' => $slot], ['User-Agent' => $userAgent]);
    }

    /**
     * Asks for a challenge and sends one attempt for $slot.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function checkIn(string $slot = 'am_in', array $overrides = [], float $face = 0.0, ?array $at = self::NEAR): TestResponse
    {
        $token = $overrides['token'] ?? $this->challenge($slot)->assertCreated()->json('data.token');

        return $this->post('/api/student/check-ins', array_merge([
            'token' => $token,
            'slot' => $slot,
            'photo' => $this->selfie(),
            'embedding' => json_encode($this->template($face)),
            'liveness_passed' => '1',
            'latitude' => $at[0] ?? null,
            'longitude' => $at[1] ?? null,
            'accuracy_m' => $at ? 12 : null,
        ], $overrides), ['Accept' => 'application/json', 'User-Agent' => self::PHONE]);
    }

    /** A real image file (tests/fixtures): fake images would need the GD extension. */
    private function selfie(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('selfie.jpg', file_get_contents(base_path('tests/fixtures/selfie-480x640.jpg')));
    }

    private function entry(): ?DtrEntry
    {
        return DtrEntry::query()->where('deployment_id', $this->deployment->id)->whereDate('log_date', '2026-11-17')->first();
    }

    /** @return array<string, mixed> */
    private function slot(string $slot): array
    {
        return collect($this->getJson('/api/student/check-ins/today')->assertOk()->json('data.slots'))->firstWhere('slot', $slot);
    }

    // Scoring

    public function test_similarity_reproduces_humans_score(): void
    {
        $this->assertSame(1.0, CheckInService::similarity($this->template(), $this->template()));
        $this->assertSame(0.8, CheckInService::similarity($this->template(), $this->template(0.2)));
        $this->assertSame(0.4, CheckInService::similarity($this->template(), $this->template(0.35)));
        $this->assertSame(0.0, CheckInService::similarity($this->template(), $this->template(1.0)));
        $this->assertSame(0.0, CheckInService::similarity($this->template(), [0.0]));
    }

    // Check-in

    public function test_a_verified_check_in_puts_the_server_time_in_the_dtr_slot(): void
    {
        $this->asStudent();

        $this->checkIn('am_in', face: 0.2)
            ->assertCreated()
            ->assertJsonPath('data.slot', 'am_in')
            ->assertJsonPath('data.time', '08:02')
            ->assertJsonPath('data.face_score', 0.8)
            ->assertJsonPath('data.distance_m', 44)
            ->assertJsonPath('data.radius_m', 150)
            ->assertJsonPath('data.flags', [])
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('meta.kept.id', DtrCheckIn::sole()->id)
            ->assertJsonMissingPath('data.photo_path')
            ->assertJsonMissingPath('data.location');

        $attempt = DtrCheckIn::sole();
        Storage::disk('local')->assertExists($attempt->photo_path);
        $this->assertSame('08:02', $this->entry()->time('am_in'));
        $this->assertSame($attempt->id, $this->entry()->am_in_check_in_id);
        $this->assertSame($this->entry()->weekly_report_id, $this->entry()->weeklyReport->id);

        $this->assertEquals(['source' => 'check_in', 'time' => '08:02', 'flags' => []], array_intersect_key($this->slot('am_in'), array_flip(['source', 'time', 'flags'])));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: float, 2: array{0: float, 1: float}|null, 3: bool, 4: list<string>}> */
    public static function flaggedAttempts(): array
    {
        return [
            'another face' => [[], 0.35, self::NEAR, true, ['face']],
            'prompt not done in time' => [['liveness_passed' => '0'], 0.0, self::NEAR, true, ['liveness']],
            'outside the radius' => [[], 0.0, self::FAR, true, ['location']],
            'no location' => [[], 0.0, null, true, ['location']],
            'unconfirmed pin' => [[], 0.0, self::NEAR, false, ['pin']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array{0: float, 1: float}|null  $at
     * @param  list<string>  $flags
     */
    #[DataProvider('flaggedAttempts')]
    public function test_a_failed_check_is_flagged_but_still_fills_the_slot(array $overrides, float $face, ?array $at, bool $pinConfirmed, array $flags): void
    {
        if (! $pinConfirmed) {
            $this->partner->update(['location_confirmed_at' => null]);
        }
        $this->asStudent();

        $this->checkIn('am_in', $overrides, $face, $at)
            ->assertCreated()
            ->assertJsonPath('data.flags', $flags)
            ->assertJsonPath('data.verified', false);

        $this->assertSame('08:02', $this->entry()->time('am_in'));
        $this->assertSame($flags, $this->slot('am_in')['flags']);
    }

    public function test_retries_keep_the_first_passing_attempt(): void
    {
        $this->asStudent();

        $this->checkIn('am_in', face: 0.35)->assertCreated()->assertJsonPath('meta.kept.flags', ['face']);

        $this->travelTo('2026-11-17 08:04:00');
        $passing = $this->checkIn('am_in')->assertCreated()->assertJsonPath('meta.kept.verified', true)->json('data.id');

        $this->travelTo('2026-11-17 08:06:00');
        $this->checkIn('am_in')
            ->assertCreated()
            ->assertJsonPath('meta.kept.id', $passing)
            ->assertJsonPath('meta.kept.time', '08:04')
            ->assertJsonPath('meta.window_ends_at', '2026-11-17T08:07:00+08:00');

        $this->assertSame(3, DtrCheckIn::count());
        $this->assertSame('08:04', $this->entry()->time('am_in'));
        $this->assertSame($passing, $this->entry()->am_in_check_in_id);
    }

    public function test_without_a_passing_attempt_the_best_face_score_is_kept(): void
    {
        $this->asStudent();

        $this->checkIn('am_in', face: 0.4)->assertCreated();
        $this->travelTo('2026-11-17 08:03:00');
        $best = $this->checkIn('am_in', face: 0.35)->assertCreated()->json('data.id');
        $this->travelTo('2026-11-17 08:04:00');
        $this->checkIn('am_in', face: 0.4)->assertCreated()->assertJsonPath('meta.kept.id', $best);

        $this->assertSame('08:03', $this->entry()->time('am_in'));
    }

    public function test_the_slot_closes_five_minutes_after_its_first_attempt(): void
    {
        $this->asStudent();
        $this->checkIn('am_in', face: 0.35)->assertCreated();

        $this->travelTo('2026-11-17 08:07:00');
        $this->assertTrue($this->slot('am_in')['open']);
        $token = $this->challenge('am_in')->assertCreated()->json('data.token');

        $this->travelTo('2026-11-17 08:07:01');
        $this->assertFalse($this->slot('am_in')['open']);
        $this->challenge('am_in')->assertUnprocessable()->assertJsonValidationErrors(['slot' => 'already checked in']);
        $this->checkIn('am_in', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors(['slot' => 'already checked in']);
        $this->assertSame(1, DtrCheckIn::count());
    }

    // DTR interplay

    public function test_a_time_typed_by_hand_cannot_be_checked_in(): void
    {
        $this->travelTo('2026-11-17 12:30:00');
        $this->asStudent();
        $this->putJson('/api/student/dtr/2026-11-17', ['am_in' => '08:00', 'am_out' => '12:00'])->assertCreated();

        $this->assertSame('manual', $this->slot('am_in')['source']);
        $this->challenge('am_in')->assertUnprocessable()->assertJsonValidationErrors(['slot' => 'typed by hand']);
        $this->assertSame(0, DtrCheckIn::count());
    }

    public function test_editing_a_checked_in_time_by_hand_makes_it_manual(): void
    {
        $this->asStudent();
        $this->checkIn('am_in')->assertCreated();
        $this->travelTo('2026-11-17 12:01:00');
        $this->checkIn('am_out')->assertCreated();
        $amOut = $this->entry()->am_out_check_in_id;

        // Same AM out, earlier AM in: only AM in turns manual.
        $this->putJson('/api/student/dtr/2026-11-17', ['am_in' => '08:00', 'am_out' => '12:01'])->assertOk();

        $this->assertNull($this->entry()->am_in_check_in_id);
        $this->assertSame($amOut, $this->entry()->am_out_check_in_id);
        $this->assertSame('manual', $this->slot('am_in')['source']);
        $this->assertSame('check_in', $this->slot('am_out')['source']);
        $this->assertSame(2, DtrCheckIn::count(), 'the attempts stay in the log');
    }

    public function test_times_must_stay_in_order(): void
    {
        $this->asStudent();

        $this->checkIn('am_out')->assertUnprocessable()->assertJsonValidationErrors(['slot' => 'AM in first']);
        $this->checkIn('pm_in')->assertCreated();
        $this->checkIn('am_in')->assertUnprocessable()->assertJsonValidationErrors(['slot' => 'your PM in is 08:02']);
    }

    public function test_a_submitted_week_cannot_be_checked_in(): void
    {
        $this->asStudent();
        $this->checkIn('am_in')->assertCreated();
        $report = $this->entry()->weeklyReport;
        $report->update(['tasks' => 'Set up the network printers and documented the IP plan.']);
        $this->postJson("/api/student/reports/{$report->id}/submit")->assertOk();

        $today = $this->getJson('/api/student/check-ins/today')->assertOk();
        $this->assertFalse($today->json('data.ready'));
        $this->assertNotNull($today->json('data.not_ready_reason'));
        $this->travelTo('2026-11-17 12:00:00');
        $this->challenge('am_out')->assertUnprocessable()->assertJsonValidationErrors('check_in');
    }

    // Guards

    public function test_check_in_needs_a_phone(): void
    {
        $this->asStudent();

        $this->challenge('am_in', self::DESKTOP)->assertUnprocessable()->assertJsonValidationErrors(['check_in' => 'phones only']);

        $token = $this->challenge('am_in')->assertCreated()->json('data.token');
        $this->post('/api/student/check-ins', [
            'token' => $token, 'slot' => 'am_in', 'photo' => $this->selfie(),
            'embedding' => json_encode($this->template()), 'liveness_passed' => '1',
        ], ['Accept' => 'application/json', 'User-Agent' => self::DESKTOP])
            ->assertUnprocessable()->assertJsonValidationErrors(['check_in' => 'phones only']);
        $this->assertSame(0, DtrCheckIn::count());
    }

    public function test_a_challenge_token_is_used_once_for_its_own_student_and_slot(): void
    {
        $this->asStudent();
        $challenge = $this->challenge('am_in')->assertCreated();
        $this->assertContains($challenge->json('data.prompt'), DtrCheckIn::PROMPTS);
        $token = $challenge->json('data.token');

        $this->checkIn('pm_in', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors(['token' => 'expired']);

        $token = $this->challenge('am_in')->json('data.token');
        $other = $this->student($this->bsit, self::TAGUM, name: 'Other Intern');
        $this->deploy($other, $this->partner);
        $this->approvedEnrolment($other);
        $this->as($other->user)->checkIn('am_in', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->asStudent();
        $token = $this->challenge('am_in')->json('data.token');
        $this->checkIn('am_in', ['token' => $token])->assertCreated();
        $this->checkIn('am_in', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');

        $token = $this->challenge('am_in')->json('data.token');
        $this->travel(121)->seconds();
        $this->checkIn('am_in', ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertSame(1, DtrCheckIn::count());
    }

    public function test_the_attempt_is_validated(): void
    {
        $this->asStudent();

        $this->checkIn('am_in', [
            'slot' => 'noon', 'photo' => null, 'embedding' => json_encode([0.1]),
            'liveness_passed' => 'maybe', 'latitude' => 91, 'longitude' => null, 'accuracy_m' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['slot', 'photo', 'embedding', 'liveness_passed', 'latitude', 'longitude', 'accuracy_m']);
        $this->assertSame(0, DtrCheckIn::count());
    }

    public function test_a_student_without_an_approved_selfie_is_not_ready(): void
    {
        FaceEnrolment::query()->update(['status' => FaceEnrolmentStatus::Pending]);
        $this->asStudent();

        $this->getJson('/api/student/check-ins/today')
            ->assertOk()
            ->assertJsonPath('data.ready', false)
            ->assertJsonPath('data.partner.company_name', 'Host Co')
            ->assertJsonPath('data.partner.pin_confirmed', true);
        $this->assertStringContainsString('Set up photo check-in', $this->getJson('/api/student/check-ins/today')->json('data.not_ready_reason'));
        $this->challenge('am_in')->assertUnprocessable()->assertJsonValidationErrors(['check_in' => 'Set up photo check-in']);
    }

    public function test_only_students_reach_check_in(): void
    {
        $this->getJson('/api/student/check-ins/today')->assertUnauthorized();
        $this->postJson('/api/student/check-ins/challenge', ['slot' => 'am_in'])->assertUnauthorized();

        $this->as($this->partner->user);
        $this->getJson('/api/student/check-ins/today')->assertForbidden();
        $this->challenge('am_in')->assertForbidden();
        $this->as(User::factory()->role(UserRole::Admin)->create());
        $this->postJson('/api/student/check-ins', [])->assertForbidden();
    }
    // Partner: exceptions-only daily verification

    /** @return array<string, mixed> */
    private function partnerDay(string $date): ?array
    {
        return collect($this->getJson('/api/partner/dtr')->assertOk()->json('data'))->firstWhere('date', $date);
    }

    /** A full day from verified check-ins at 08:00, 12:00, 13:00 and 17:00. */
    private function photoDay(): void
    {
        foreach (['08:00' => 'am_in', '12:00' => 'am_out', '13:00' => 'pm_in', '17:00' => 'pm_out'] as $time => $slot) {
            $this->travelTo("2026-11-17 {$time}:00");
            $this->checkIn($slot)->assertCreated()->assertJsonPath('data.verified', true);
        }
    }

    public function test_a_day_verified_by_photo_check_in_is_left_out_of_the_partners_list(): void
    {
        $this->asStudent();
        $this->photoDay();
        $this->putJson('/api/student/dtr/2026-11-16', ['am_in' => '08:00', 'am_out' => '12:00'])->assertCreated();

        $this->getJson('/api/student/dtr?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.1.date', '2026-11-17')
            ->assertJsonPath('data.1.verification', 'verified')
            ->assertJsonPath('data.1.photo_verified', true)
            ->assertJsonPath('data.1.check_ins.pm_out.verified', true)
            ->assertJsonPath('data.1.editable', true)
            ->assertJsonPath('data.0.verification', 'pending')
            ->assertJsonPath('data.0.check_ins.am_in', null);

        $this->as($this->partner->user);
        $this->getJson('/api/partner/dtr')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', '2026-11-16')
            ->assertJsonPath('data.0.check_ins.am_in', null)
            ->assertJsonPath('meta.pending', 1)
            ->assertJsonPath('meta.photo_verified', 1);
    }

    public function test_a_flagged_check_in_or_an_edited_time_puts_the_day_back_on_the_partners_list(): void
    {
        $this->asStudent();
        $this->checkIn('am_in', at: self::FAR)->assertCreated();

        $this->as($this->partner->user);
        $day = $this->partnerDay('2026-11-17');
        $this->assertSame('pending', $day['verification']);
        $this->assertSame(['location'], $day['check_ins']['am_in']['flags']);
        $this->assertGreaterThan(150, $day['check_ins']['am_in']['distance_m']);

        // A verified day, then the student edits a time: that slot is manual, so the day is back.
        $this->deployment->dtrEntries()->delete();
        DtrCheckIn::query()->delete();
        $this->asStudent();
        $this->photoDay();
        $this->putJson('/api/student/dtr/2026-11-17', ['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '16:30'])->assertOk();

        $this->as($this->partner->user);
        $day = $this->partnerDay('2026-11-17');
        $this->assertSame('pending', $day['verification']);
        $this->assertFalse($day['photo_verified']);
        $this->assertNull($day['check_ins']['pm_out']);
        $this->assertTrue($day['check_ins']['am_in']['verified']);
    }

    public function test_the_partners_flag_wins_over_photo_check_in(): void
    {
        $this->asStudent();
        $this->photoDay();

        $this->as($this->partner->user);
        $this->assertNull($this->partnerDay('2026-11-17'));
        $this->postJson("/api/partner/interns/{$this->deployment->id}/dtr/2026-11-17/flag", ['note' => 'You left early that day.'])->assertOk();

        $this->assertSame('flagged', $this->partnerDay('2026-11-17')['verification']);
        $this->assertSame(0, $this->getJson('/api/partner/dtr')->json('meta.photo_verified'));
    }

    public function test_the_hosting_partner_can_see_a_check_in_photo(): void
    {
        $this->asStudent();
        $id = $this->checkIn('am_in')->assertCreated()->json('data.id');
        $url = "/api/partner/check-ins/{$id}/photo";

        $this->get($url)->assertForbidden(); // students: role:partner only

        $this->as($this->partner->user);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(file_get_contents(base_path('tests/fixtures/selfie-480x640.jpg')), $response->streamedContent());

        $this->as($this->partner('Other Co', self::TAGUM, 2)->user);
        $this->get($url)->assertForbidden();

        Storage::disk('local')->delete(DtrCheckIn::findOrFail($id)->photo_path);
        $this->as($this->partner->user);
        $this->get($url)->assertNotFound();
        $this->get('/api/partner/check-ins/999999/photo')->assertNotFound();
    }
    // Photo deletion

    public function test_check_in_photos_are_deleted_ninety_days_after_the_deployment_closes(): void
    {
        $this->asStudent();
        $closed = DtrCheckIn::findOrFail($this->checkIn('am_in')->assertCreated()->json('data.id'));

        // A second intern at the site, whose placement is withdrawn the same day.
        $other = $this->student($this->bsit, self::TAGUM, name: 'Other Intern');
        $otherDeployment = $this->deploy($other, $this->partner);
        $this->approvedEnrolment($other);
        $withdrawn = DtrCheckIn::findOrFail($this->as($other->user)->checkIn('am_in')->assertCreated()->json('data.id'));

        // A third, still active.
        $active = $this->student($this->bsit, self::TAGUM, name: 'Active Intern');
        $this->deploy($active, $this->partner);
        $this->approvedEnrolment($active);
        $kept = DtrCheckIn::findOrFail($this->as($active->user)->checkIn('am_in')->assertCreated()->json('data.id'));

        $this->deployment->update(['status' => DeploymentStatus::Closed, 'closed_at' => now()]);
        $otherDeployment->update(['status' => DeploymentStatus::Withdrawn]);

        $this->travel(89)->days();
        $this->artisan('gias:purge-check-in-photos')->expectsOutputToContain('Deleted 0')->assertSuccessful();

        $this->travel(2)->days();
        $this->artisan('gias:purge-check-in-photos')->expectsOutputToContain('Deleted 2')->assertSuccessful();

        foreach ([$closed, $withdrawn] as $checkIn) {
            Storage::disk('local')->assertMissing($checkIn->photo_path);
            $this->assertNull($checkIn->fresh()->photo_path);
        }
        Storage::disk('local')->assertExists($kept->photo_path);
        $this->assertSame($kept->photo_path, $kept->fresh()->photo_path);

        // The times and statuses stay.
        $this->assertSame('08:02', $this->entry()->time('am_in'));
        $this->assertSame($closed->id, $this->entry()->am_in_check_in_id);
        $this->assertTrue($closed->fresh()->passed());
    }

    public function test_photos_left_behind_by_a_deleted_deployment_are_removed(): void
    {
        $this->asStudent();
        $own = DtrCheckIn::findOrFail($this->checkIn('am_in')->assertCreated()->json('data.id'));
        Storage::disk('local')->put('check-ins/999999/left-behind.jpg', 'jpeg');
        Storage::disk('local')->put('check-ins/stray/file.jpg', 'jpeg');

        $this->artisan('gias:purge-check-in-photos')->expectsOutputToContain('Deleted 2')->assertSuccessful();

        Storage::disk('local')->assertMissing('check-ins/999999');
        Storage::disk('local')->assertMissing('check-ins/stray');
        Storage::disk('local')->assertExists($own->photo_path);
    }
}
