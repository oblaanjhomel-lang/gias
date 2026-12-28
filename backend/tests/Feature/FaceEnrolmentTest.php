<?php

namespace Tests\Feature;

use App\Enums\FaceEnrolmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\FaceEnrolment;
use App\Models\Institute;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Services\AccountService;
use App\Services\FaceEnrolmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Photo check-in enrolment: optional consent + selfie + face template, reviewed by the
 * student's coordinator (or the admin), deleted when no longer needed.
 */
class FaceEnrolmentTest extends TestCase
{
    use RefreshDatabase;

    private Program $bsit;

    private Program $bsab;

    private User $admin;

    private User $bsitCoordinator;

    private User $bsabCoordinator;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);

        $this->bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $this->bsab = Program::create(['code' => 'BSAB', 'name' => 'BS Agribusiness']);
        $this->admin = User::factory()->role(UserRole::Admin)->create();
        $this->bsitCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsit->id]);
        $this->bsabCoordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsab->id]);
    }

    // Fixture helpers

    /** @return list<float> */
    private function embedding(float $seed = 1.0): array
    {
        return array_map(fn (int $i) => round(sin($i * $seed) * 0.1, 6), range(1, 1024));
    }

    /** Real image files (tests/fixtures): fake images would need the GD extension. */
    private function selfie(string $fixture = 'selfie-480x640.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($fixture, file_get_contents(base_path("tests/fixtures/{$fixture}")));
    }

    private function student(?Program $program = null, UserStatus $status = UserStatus::Active): User
    {
        return Student::factory()
            ->for(User::factory()->role(UserRole::Student)->status($status)->state(['program_id' => ($program ?? $this->bsit)->id]))
            ->create()
            ->user;
    }

    /** Submits an enrolment as the student and returns it. */
    private function enrol(User $student, float $seed = 1.0): FaceEnrolment
    {
        $this->app['auth']->forgetGuards();
        $id = $this->actingAs($student, 'web')->post('/api/student/face-enrolment', [
            'photo' => $this->selfie(),
            'embedding' => json_encode($this->embedding($seed)),
            'consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        return FaceEnrolment::findOrFail($id);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    /** @return array<string, mixed> */
    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@student.dnsc.edu.ph',
            'password' => 'student-pass-1',
            'password_confirmation' => 'student-pass-1',
            'student_number' => '2023-01234',
            'program_id' => $this->bsit->id,
            'year_level' => 3,
            'contact_number' => '09171234567',
            'address' => 'Purok 3, Magugpo Poblacion',
            'city' => 'Tagum City',
            'province' => 'Davao del Norte',
        ], $overrides);
    }

    // Registration

    public function test_a_student_who_consents_at_registration_has_a_pending_enrolment(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $this->post('/api/register/student', $this->registration([
            'face_photo' => $this->selfie(),
            'face_embedding' => json_encode($this->embedding()),
            'face_consent' => '1',
        ]), ['Accept' => 'application/json'])->assertCreated();

        $enrolment = FaceEnrolment::sole();
        $this->assertSame(FaceEnrolmentStatus::Pending, $enrolment->status);
        $this->assertSame('2026-12-15', $enrolment->consent_version);
        $this->assertTrue($enrolment->consented_at->equalTo(now()));
        $this->assertSame($this->embedding(), $enrolment->embedding);
        Storage::disk('local')->assertExists($enrolment->photo_path);

        // The template is encrypted at rest.
        $raw = DB::table('face_enrolments')->value('embedding');
        $this->assertStringNotContainsString((string) $this->embedding()[0], $raw);
    }

    public function test_registration_without_consent_has_no_enrolment(): void
    {
        $this->postJson('/api/register/student', $this->registration())->assertCreated();

        $this->assertSame(0, FaceEnrolment::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function incompleteRegistrationFaces(): array
    {
        return [
            'selfie without consent' => [['face_photo' => true, 'face_embedding' => true], ['face_consent']],
            'selfie without a template' => [['face_photo' => true, 'face_consent' => '1'], ['face_embedding']],
            'template of the wrong length' => [['face_photo' => true, 'face_embedding' => [0.1, 0.2], 'face_consent' => '1'], ['face_embedding']],
        ];
    }

    /**
     * @param  array<string, mixed>  $face  true = a valid value
     * @param  list<string>  $errors
     */
    #[DataProvider('incompleteRegistrationFaces')]
    public function test_registration_face_fields_go_together(array $face, array $errors): void
    {
        $valid = ['face_photo' => $this->selfie(), 'face_embedding' => json_encode($this->embedding())];
        $fields = array_map(fn ($v) => $v === true ? null : $v, $face);
        foreach ($face as $key => $value) {
            if ($value === true) {
                $fields[$key] = $valid[$key];
            } elseif ($key === 'face_embedding') {
                $fields[$key] = json_encode($value);
            }
        }

        $this->post('/api/register/student', $this->registration($fields), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);

        $this->assertSame(0, User::where('role', UserRole::Student)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_approving_the_registration_approves_its_selfie_and_returning_it_does_not(): void
    {
        $approved = $this->student(status: UserStatus::Pending);
        $returned = $this->student(status: UserStatus::Pending);
        foreach ([$approved, $returned] as $student) {
            app(FaceEnrolmentService::class)
                ->submitForRegistration($student->student, $this->selfie(), $this->embedding());
        }

        // Shown on the registration card.
        $this->as($this->bsitCoordinator)->getJson('/api/approvals/students')
            ->assertOk()
            ->assertJsonPath('data.0.face_enrolment.status', 'pending')
            ->assertJsonPath('data.0.face_enrolment.has_photo', true)
            ->assertJsonMissingPath('data.0.face_enrolment.embedding');

        $this->postJson("/api/approvals/students/{$approved->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.face_enrolment.status', 'approved');
        $this->postJson("/api/approvals/students/{$returned->id}/return", ['reason' => 'Your student number does not match our list.'])
            ->assertOk()
            ->assertJsonPath('data.face_enrolment.status', 'pending');

        $this->assertSame(FaceEnrolmentStatus::Approved, $approved->student->faceEnrolments()->sole()->status);
        $this->assertSame($this->bsitCoordinator->id, $approved->student->faceEnrolments()->sole()->reviewed_by);
    }

    // Student: enrol, re-enrol, withdraw

    public function test_a_student_enrols_and_sees_it_waiting_for_review(): void
    {
        $student = $this->student();

        $this->as($student)->getJson('/api/student/face-enrolment')
            ->assertOk()
            ->assertExactJson(['data' => ['approved' => null, 'pending' => null, 'returned' => null, 'consent_version' => '2026-12-15']]);

        $enrolment = $this->enrol($student);

        $this->as($student)->getJson('/api/student/face-enrolment')
            ->assertOk()
            ->assertJsonPath('data.pending.id', $enrolment->id)
            ->assertJsonPath('data.pending.status', 'pending')
            ->assertJsonPath('data.approved', null)
            ->assertJsonMissingPath('data.pending.embedding');
    }

    public function test_a_new_submission_replaces_a_pending_one_and_its_photo(): void
    {
        $student = $this->student();
        $first = $this->enrol($student, 1.0);
        $second = $this->enrol($student, 2.0);

        $this->assertModelMissing($first);
        Storage::disk('local')->assertMissing($first->photo_path);
        Storage::disk('local')->assertExists($second->photo_path);
        $this->assertSame($this->embedding(2.0), $second->embedding);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSubmissions(): array
    {
        return [
            'no consent' => [['consent' => null], 'consent'],
            'consent refused' => [['consent' => '0'], 'consent'],
            'no selfie' => [['photo' => null], 'photo'],
            'selfie is a PNG' => [['photo' => 'png'], 'photo'],
            'selfie too small' => [['photo' => 'small'], 'photo'],
            'template too short' => [['embedding' => [0.1]], 'embedding'],
            'template not numbers' => [['embedding' => 'text'], 'embedding.0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidSubmissions')]
    public function test_submission_validation(array $override, string $error): void
    {
        $fields = ['photo' => $this->selfie(), 'embedding' => json_encode($this->embedding()), 'consent' => '1'];
        foreach ($override as $key => $value) {
            $fields[$key] = match (true) {
                $value === 'png' => $this->selfie('selfie-480x640.png'),
                $value === 'small' => $this->selfie('selfie-200x200.jpg'),
                $value === 'text' => json_encode(array_fill(0, 1024, 'abc')),
                is_array($value) => json_encode($value),
                default => $value,
            };
        }

        $this->as($this->student())->post('/api/student/face-enrolment', array_filter($fields, fn ($v) => $v !== null), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($error);

        $this->assertSame(0, FaceEnrolment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_student_withdraws_consent_and_all_face_data_is_deleted(): void
    {
        $student = $this->student();
        $approved = $this->enrol($student, 1.0);
        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$approved->id}/approve")->assertOk();
        $pending = $this->enrol($student, 2.0);

        $this->as($student)->deleteJson('/api/student/face-enrolment')->assertNoContent();

        $this->assertSame(0, FaceEnrolment::count());
        Storage::disk('local')->assertMissing([$approved->photo_path, $pending->photo_path]);
    }

    public function test_deactivating_a_student_deletes_their_face_data(): void
    {
        $student = $this->student();
        $kept = $this->student();
        $enrolment = $this->enrol($student);
        $other = $this->enrol($kept);

        app(AccountService::class)->changeStatus($this->admin, $student, UserStatus::Inactive);

        $this->assertModelMissing($enrolment);
        Storage::disk('local')->assertMissing($enrolment->photo_path);
        $this->assertModelExists($other);
        Storage::disk('local')->assertExists($other->photo_path);
    }

    // Review

    public function test_the_queue_lists_pending_enrolments_of_active_students_in_the_reviewers_program(): void
    {
        $bsit = $this->enrol($this->student($this->bsit));
        $bsab = $this->enrol($this->student($this->bsab));
        $approved = $this->enrol($this->student($this->bsit));
        $this->as($this->admin)->postJson("/api/face-enrolments/{$approved->id}/approve")->assertOk();
        // A pending registration is reviewed on its registration card instead.
        app(FaceEnrolmentService::class)
            ->submitForRegistration($this->student($this->bsit, UserStatus::Pending)->student, $this->selfie(), $this->embedding());

        $this->as($this->bsitCoordinator)->getJson('/api/face-enrolments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bsit->id)
            ->assertJsonPath('data.0.student.program', 'BSIT')
            ->assertJsonMissingPath('data.0.embedding');
        $this->getJson('/api/approvals/counts')->assertJsonPath('face_enrolments_pending', 1);

        $this->as($this->admin)->getJson('/api/face-enrolments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.id', $bsab->id);
        $this->getJson('/api/approvals/counts')->assertJsonPath('face_enrolments_pending', 2);
    }

    public function test_approving_replaces_the_previous_face_and_deletes_its_data(): void
    {
        $student = $this->student();
        $old = $this->enrol($student, 1.0);
        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$old->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $oldPhoto = $old->photo_path;
        $new = $this->enrol($student, 2.0);
        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$new->id}/approve")->assertOk();

        $old->refresh();
        $this->assertSame(FaceEnrolmentStatus::Replaced, $old->status);
        $this->assertNull($old->embedding);
        $this->assertNull($old->photo_path);
        Storage::disk('local')->assertMissing($oldPhoto);
        Storage::disk('local')->assertExists($new->photo_path);

        $this->as($student)->getJson('/api/student/face-enrolment')
            ->assertJsonPath('data.approved.id', $new->id)
            ->assertJsonPath('data.pending', null);
    }

    public function test_returning_needs_a_reason_and_deletes_the_selfie(): void
    {
        $student = $this->student();
        $enrolment = $this->enrol($student);
        $path = $enrolment->photo_path;

        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$enrolment->id}/return", ['reason' => 'blurry'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->postJson("/api/face-enrolments/{$enrolment->id}/return", ['reason' => 'Your face is too dark. Face a window.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.has_photo', false);

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($enrolment->fresh()->embedding);

        $this->as($student)->getJson('/api/student/face-enrolment')
            ->assertJsonPath('data.returned.review_note', 'Your face is too dark. Face a window.')
            ->assertJsonPath('data.pending', null);

        // Reviewed already.
        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$enrolment->id}/approve")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_a_dean_reviews_only_their_own_institutes_enrolments(): void
    {
        $institute = Institute::create(['code' => 'IX', 'name' => 'Institute X']);
        $this->bsit->forceFill(['institute_id' => $institute->id])->save();
        $dean = User::factory()->role(UserRole::Dean)->create(['institute_id' => $institute->id]);
        $own = $this->enrol($this->student($this->bsit));
        $other = $this->enrol($this->student($this->bsab));

        $this->as($dean)->getJson('/api/face-enrolments')->assertOk()->assertJsonPath('data.*.id', [$own->id]);
        $this->getJson('/api/approvals/counts')->assertJsonPath('face_enrolments_pending', 1);
        $this->get("/api/face-enrolments/{$own->id}/photo")->assertOk();
        $this->getJson("/api/face-enrolments/{$other->id}/photo")->assertForbidden();
        $this->postJson("/api/face-enrolments/{$other->id}/approve")->assertForbidden();
        $this->postJson("/api/face-enrolments/{$own->id}/approve")->assertOk();

        $this->assertSame(FaceEnrolmentStatus::Approved, $own->fresh()->status);
        $this->assertSame(FaceEnrolmentStatus::Pending, $other->fresh()->status);
    }

    public function test_only_the_admin_or_the_students_coordinator_reviews(): void
    {
        $student = $this->student($this->bsit);
        $enrolment = $this->enrol($student);

        $this->as($this->bsabCoordinator)->postJson("/api/face-enrolments/{$enrolment->id}/approve")->assertForbidden();
        $this->postJson("/api/face-enrolments/{$enrolment->id}/return", ['reason' => 'Not your program at all.'])->assertForbidden();
        $this->as($student)->postJson("/api/face-enrolments/{$enrolment->id}/approve")->assertForbidden();
        $this->as($student)->getJson('/api/face-enrolments')->assertForbidden();

        $partner = User::factory()->role(UserRole::Partner)->create();
        $this->as($partner)->getJson('/api/face-enrolments')->assertForbidden();
        $this->as($partner)->getJson('/api/student/face-enrolment')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/face-enrolments')->assertUnauthorized();
        $this->getJson('/api/student/face-enrolment')->assertUnauthorized();

        $this->assertSame(FaceEnrolmentStatus::Pending, $enrolment->fresh()->status);
    }

    public function test_the_selfie_is_shown_to_the_student_and_their_reviewers_only(): void
    {
        $student = $this->student($this->bsit);
        $enrolment = $this->enrol($student);
        $url = "/api/face-enrolments/{$enrolment->id}/photo";

        foreach ([$student, $this->bsitCoordinator, $this->admin] as $viewer) {
            $this->as($viewer)->get($url)
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg');
        }

        foreach ([$this->student($this->bsit), $this->bsabCoordinator] as $viewer) {
            $this->as($viewer)->getJson($url)->assertForbidden();
        }
        $this->as(User::factory()->role(UserRole::Partner)->create())->getJson($url)->assertForbidden();

        // Deleted once returned.
        $this->as($this->bsitCoordinator)->postJson("/api/face-enrolments/{$enrolment->id}/return", ['reason' => 'Please retake in better light.'])->assertOk();
        $this->getJson($url)->assertNotFound();
    }
}
