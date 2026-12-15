<?php

namespace App\Services;

use App\Enums\FaceEnrolmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\FaceEnrolment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Face enrolment for photo check-in (1:1 verification). Consent is optional: a student
 * without an approved enrolment logs time manually.
 *
 *  - A student submits a selfie + face template, at registration or later. It waits as
 *    `pending` for their program's coordinator (or the admin). A newer submission replaces
 *    a pending one.
 *  - At registration, approving the account approves its enrolment. Afterwards, enrolments
 *    are reviewed on their own (queue()).
 *  - Approving makes it the student's face; an older approved one becomes `replaced`.
 *  - Data minimisation: the selfie and template are deleted as soon as they are no longer
 *    needed (returned, replaced), when the student withdraws consent, and when the account
 *    is deactivated (purge()).
 */
class FaceEnrolmentService
{
    private const DISK = 'local';

    /**
     * The student's approved, pending and latest returned enrolment.
     *
     * @return array{approved: FaceEnrolment|null, pending: FaceEnrolment|null, returned: FaceEnrolment|null}
     */
    public function summary(User $student): array
    {
        $profile = $this->profileOf($student);

        $latest = fn (FaceEnrolmentStatus $status) => $profile->faceEnrolments()
            ->where('status', $status)
            ->latest('id')
            ->first();

        $pending = $latest(FaceEnrolmentStatus::Pending);
        $returned = $latest(FaceEnrolmentStatus::Returned);

        return [
            'approved' => $latest(FaceEnrolmentStatus::Approved),
            'pending' => $pending,
            // Only worth showing while nothing newer is waiting.
            'returned' => $pending === null || ($returned !== null && $returned->id > $pending->id) ? $returned : null,
        ];
    }

    /**
     * A signed-in student enrols (or re-enrols). Any pending submission is replaced.
     *
     * @param  list<float>  $embedding
     */
    public function submit(User $student, UploadedFile $photo, array $embedding): FaceEnrolment
    {
        $profile = $this->profileOf($student);

        return $this->storing($profile, $photo, fn (string $path) => DB::transaction(function () use ($profile, $path, $embedding) {
            $this->discard($profile->faceEnrolments()->where('status', FaceEnrolmentStatus::Pending)->get());

            return $this->createPending($profile, $path, $embedding);
        }));
    }

    /**
     * Registration: called inside the registration's transaction. Returns the stored photo
     * path, so the caller can delete it if the transaction rolls back.
     *
     * @param  list<float>  $embedding
     */
    public function submitForRegistration(Student $profile, UploadedFile $photo, array $embedding): string
    {
        $path = $this->storePhoto($profile, $photo);
        $this->createPending($profile, $path, $embedding);

        return $path;
    }

    /**
     * Pending enrolments of active students the actor reviews (admin: all; coordinator: own
     * program). Pending registrations are reviewed with the registration instead.
     *
     * @return Collection<int, FaceEnrolment>
     */
    public function queue(User $actor): Collection
    {
        return $this->pendingForActiveStudents($actor)
            ->with('student.user.program')
            ->oldest('id')
            ->get();
    }

    public function pendingCount(User $actor): int
    {
        return $this->pendingForActiveStudents($actor)->count();
    }

    public function approve(User $actor, FaceEnrolment $enrolment): FaceEnrolment
    {
        $this->authorizeReview($actor, $enrolment);

        DB::transaction(function () use ($actor, $enrolment) {
            $locked = $this->lockPending($enrolment);

            $this->discard(
                $locked->student->faceEnrolments()->where('status', FaceEnrolmentStatus::Approved)->get(),
                FaceEnrolmentStatus::Replaced,
            );

            $locked->forceFill([
                'status' => FaceEnrolmentStatus::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();
        });

        return $enrolment->refresh()->load('student.user.program');
    }

    public function return(User $actor, FaceEnrolment $enrolment, string $reason): FaceEnrolment
    {
        $this->authorizeReview($actor, $enrolment);

        DB::transaction(function () use ($actor, $enrolment, $reason) {
            $locked = $this->lockPending($enrolment);

            $this->discard(collect([$locked]), FaceEnrolmentStatus::Returned);

            $locked->forceFill([
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $reason,
            ])->save();
        });

        return $enrolment->refresh()->load('student.user.program');
    }

    /**
     * Approving a student's registration also approves the selfie they sent with it.
     */
    public function approveWithRegistration(User $actor, User $student): void
    {
        $pending = $student->student?->faceEnrolments()->where('status', FaceEnrolmentStatus::Pending)->latest('id')->first();

        if ($pending !== null) {
            $this->approve($actor, $pending);
        }
    }

    /**
     * The selfie: the student themselves, the admin, or their program's coordinator.
     */
    public function photo(User $viewer, FaceEnrolment $enrolment): StreamedResponse
    {
        $owner = $enrolment->student->user;

        if (! $viewer->is($owner)) {
            Gate::forUser($viewer)->authorize('manageStudent', $owner);
        }

        $disk = Storage::disk(self::DISK);

        if ($enrolment->photo_path === null || ! $disk->exists($enrolment->photo_path)) {
            throw new NotFoundHttpException('This photo has been deleted.');
        }

        return $disk->response($enrolment->photo_path, 'face.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The student withdraws consent: every enrolment, selfie and template is deleted.
     */
    public function withdraw(User $student): void
    {
        $this->purge($student);
    }

    /**
     * Deletes all of a student's face data (rows, selfies, templates). Safe to call for any user.
     */
    public function purge(User $user): void
    {
        $profile = $user->role === UserRole::Student ? $user->student : null;

        if ($profile === null) {
            return;
        }

        $paths = $profile->faceEnrolments()->whereNotNull('photo_path')->pluck('photo_path')->all();
        $profile->faceEnrolments()->delete();

        // After commit, so a rolled-back deactivation doesn't lose the photos.
        DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($paths));
    }

    // Internals

    /**
     * @param  list<float>  $embedding
     */
    private function createPending(Student $profile, string $path, array $embedding): FaceEnrolment
    {
        return $profile->faceEnrolments()->create([
            'status' => FaceEnrolmentStatus::Pending,
            'embedding' => array_map('floatval', array_values($embedding)),
            'photo_path' => $path,
            'consent_version' => config('gias.face.consent_version'),
            'consented_at' => now(),
        ]);
    }

    /**
     * Stores the photo, runs $write, and deletes the photo again if $write fails.
     *
     * @template T
     *
     * @param  callable(string): T  $write
     * @return T
     */
    private function storing(Student $profile, UploadedFile $photo, callable $write): mixed
    {
        $path = $this->storePhoto($profile, $photo);

        try {
            return $write($path);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }
    }

    private function storePhoto(Student $profile, UploadedFile $photo): string
    {
        $path = $photo->storeAs("face-enrolments/{$profile->id}", Str::uuid().'.jpg', self::DISK);

        if ($path === false) {
            throw new RuntimeException('Could not store the photo.');
        }

        return $path;
    }

    /**
     * Wipes the selfie and template of these enrolments. With a status the rows are kept
     * (history); without one they are deleted.
     *
     * @param  iterable<FaceEnrolment>  $enrolments
     */
    private function discard(iterable $enrolments, ?FaceEnrolmentStatus $status = null): void
    {
        foreach ($enrolments as $enrolment) {
            $path = $enrolment->photo_path;

            if ($status === null) {
                $enrolment->delete();
            } else {
                $enrolment->forceFill(['status' => $status, 'embedding' => null, 'photo_path' => null])->save();
            }

            if ($path !== null) {
                DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($path));
            }
        }
    }

    private function lockPending(FaceEnrolment $enrolment): FaceEnrolment
    {
        $locked = FaceEnrolment::query()->lockForUpdate()->findOrFail($enrolment->id);

        if ($locked->status !== FaceEnrolmentStatus::Pending) {
            throw ValidationException::withMessages([
                'status' => 'This enrolment has already been reviewed.',
            ]);
        }

        return $locked;
    }

    private function authorizeReview(User $actor, FaceEnrolment $enrolment): void
    {
        Gate::forUser($actor)->authorize('manageStudent', $enrolment->student->user);
    }

    /**
     * @return Builder<FaceEnrolment>
     */
    private function pendingForActiveStudents(User $actor): Builder
    {
        return FaceEnrolment::query()
            ->where('status', FaceEnrolmentStatus::Pending)
            ->whereHas('student.user', fn (Builder $q) => $q
                ->where('role', UserRole::Student)
                ->where('status', UserStatus::Active)
                ->when($actor->role !== UserRole::Admin, fn (Builder $q) => $actor->program_id !== null
                    ? $q->where('program_id', $actor->program_id)
                    : $q->whereRaw('false')));
    }

    private function profileOf(User $student): Student
    {
        return $student->student ?? throw new NotFoundHttpException('No student profile.');
    }
}
