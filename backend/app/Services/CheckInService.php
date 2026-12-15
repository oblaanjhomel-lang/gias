<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\FaceEnrolmentStatus;
use App\Models\Deployment;
use App\Models\DtrCheckIn;
use App\Models\DtrEntry;
use App\Models\FaceEnrolment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Photo check-in (attendance) for today's DTR slots: AM in / out, PM in / out.
 *
 *  1. challenge(): the server picks a random liveness prompt (blink, turn left, turn right) and
 *     returns a one-time token, valid for gias.check_in.challenge_seconds.
 *  2. attempt(): the phone sends the selfie, the face template, whether the prompt was done in
 *     time, and its GPS position. The server scores the face against the approved enrolment
 *     (similarity()), measures the distance to the partner's pin (PostGIS), and logs the attempt.
 *  3. Retries are allowed for gias.check_in.window_minutes from the slot's first attempt. The slot
 *     keeps the FIRST passing attempt (so the time isn't pushed later), else the one with the
 *     highest face score; its server time goes into the DTR (DtrService::recordCheckIn).
 *
 * Only students with an approved face enrolment, on a phone, with an active deployment.
 * A slot already typed by hand can't be checked in; a checked-in time edited by hand becomes manual.
 */
class CheckInService
{
    private const DISK = 'local';

    /** Photos live in check-ins/{deployment_id}/. */
    private const PHOTO_DIR = 'check-ins';

    private const PHONE_USER_AGENT = '/Android|iPhone|iPad|Mobile/i';

    public function __construct(
        private readonly DtrService $dtr,
        private readonly CheckInSettingsService $settings,
    ) {}

    /**
     * Today's slots for the check-in screen.
     *
     * @return array{date: string, ready: bool, not_ready_reason: string|null, partner: array{company_name: string, pin_confirmed: bool, has_pin: bool}|null, radius_m: int, window_minutes: int, slots: list<array<string, mixed>>}
     */
    public function today(User $student): array
    {
        $deployment = $this->activeDeployment($student, failIfMissing: false);
        $date = $this->localToday();
        $reason = $this->notReadyReason($student, $deployment, $date);

        $entry = $deployment?->dtrEntries()->whereDate('log_date', $date->toDateString())->first();
        $attempts = $deployment ? $this->attemptsFor($deployment, $date) : collect();

        return [
            'date' => $date->toDateString(),
            'ready' => $reason === null,
            'not_ready_reason' => $reason,
            'partner' => $deployment?->industryPartner ? [
                'company_name' => $deployment->industryPartner->company_name,
                'pin_confirmed' => $deployment->industryPartner->location_confirmed_at !== null,
                'has_pin' => $deployment->industryPartner->location !== null,
            ] : null,
            'radius_m' => $this->settings->current()->radius_m,
            'window_minutes' => $this->windowMinutes(),
            'slots' => array_map(
                fn (string $slot) => $this->slotState($slot, $entry, $attempts->get($slot, collect())),
                DtrEntry::TIME_FIELDS,
            ),
        ];
    }

    /**
     * A random liveness prompt and a one-time token for one attempt at $slot.
     *
     * @return array{token: string, prompt: string, expires_at: string}
     */
    public function challenge(User $student, string $slot, ?string $userAgent): array
    {
        $deployment = $this->activeDeployment($student);
        $this->ensurePhone($userAgent);
        $date = $this->localToday();
        $this->ensureReady($student, $deployment, $date);
        $this->ensureSlotOpen($deployment, $date, $slot);

        $token = Str::random(40);
        $prompt = DtrCheckIn::PROMPTS[random_int(0, count(DtrCheckIn::PROMPTS) - 1)];
        $expires = now()->addSeconds($this->challengeSeconds());

        Cache::put($this->challengeKey($token), [
            'user_id' => $student->id,
            'slot' => $slot,
            'prompt' => $prompt,
        ], $expires);

        return ['token' => $token, 'prompt' => $prompt, 'expires_at' => $expires->toIso8601String()];
    }

    /**
     * Logs one attempt and updates the slot (see the class comment).
     *
     * @param  array{token: string, slot: string, embedding: list<float>, liveness_passed: bool, latitude?: float|null, longitude?: float|null, accuracy_m?: float|null}  $data
     * @return array{attempt: DtrCheckIn, kept: DtrCheckIn, window_ends_at: string}
     */
    public function attempt(User $student, array $data, UploadedFile $photo, ?string $userAgent): array
    {
        $challenge = Cache::pull($this->challengeKey($data['token']));
        if (! is_array($challenge) || $challenge['user_id'] !== $student->id || $challenge['slot'] !== $data['slot']) {
            $this->fail('token', 'This check-in expired. Start again.');
        }

        $deployment = $this->activeDeployment($student);
        $this->ensurePhone($userAgent);
        $date = $this->localToday();
        $enrolment = $this->ensureReady($student, $deployment, $date);
        $slot = $data['slot'];
        $this->ensureSlotOpen($deployment, $date, $slot);
        $this->ensureInOrder($deployment, $date, $slot, $this->now()->format('H:i'));

        $score = self::similarity($data['embedding'], $enrolment->embedding);
        [$location, $distance] = $this->locate($deployment, $data);
        $radius = $this->settings->current()->radius_m;
        $partner = $deployment->industryPartner;

        $path = $photo->storeAs(self::PHOTO_DIR."/{$deployment->id}", Str::uuid().'.jpg', self::DISK);
        if ($path === false) {
            throw new RuntimeException('Could not store the photo.');
        }

        try {
            [$attempt, $kept] = DB::transaction(function () use ($deployment, $date, $slot, $challenge, $data, $score, $location, $distance, $radius, $partner, $path, $userAgent) {
                $attempt = DtrCheckIn::create([
                    'deployment_id' => $deployment->id,
                    'log_date' => $date->toDateString(),
                    'slot' => $slot,
                    'attempted_at' => now(),
                    'prompt' => $challenge['prompt'],
                    'liveness_passed' => (bool) $data['liveness_passed'],
                    'face_score' => $score,
                    'face_passed' => $score >= (float) config('gias.face.match_threshold'),
                    'location' => $location,
                    'accuracy_m' => isset($data['accuracy_m']) ? (int) round($data['accuracy_m']) : null,
                    'distance_m' => $distance,
                    'radius_m' => $radius,
                    'location_passed' => $distance !== null && $distance <= $radius,
                    'pin_confirmed' => $partner?->location_confirmed_at !== null,
                    'photo_path' => $path,
                    'user_agent' => $userAgent ? Str::limit($userAgent, 255, '') : null,
                ]);

                $kept = self::keep($this->attemptsFor($deployment, $date)->get($slot, collect()));
                $this->dtr->recordCheckIn($deployment, $kept);

                return [$attempt, $kept];
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        return [
            'attempt' => $attempt,
            'kept' => $kept,
            'window_ends_at' => $this->windowEnd($this->attemptsFor($deployment, $date)->get($slot))->toIso8601String(),
        ];
    }

    /**
     * Human's face similarity (@vladmandic/human match.similarity, order 2, multiplier 25,
     * normalised to 0.2–0.8): 1 for identical templates, 0 for very different ones.
     *
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function similarity(array $a, array $b): float
    {
        if (count($a) !== count($b) || $a === []) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($a as $i => $value) {
            $diff = (float) $value - (float) $b[$i];
            $sum += $diff * $diff;
        }
        $distance = round(100 * 25 * $sum) / 100;

        if ($distance == 0.0) {
            return 1.0;
        }

        $normalised = (1 - sqrt($distance) / 100 - 0.2) / (0.8 - 0.2);

        return round(max(min($normalised, 1), 0), 2);
    }

    /**
     * The attempt a slot keeps: the first passing one, else the highest face score (the
     * earliest on a tie).
     *
     * @param  Collection<int, DtrCheckIn>  $attempts  oldest first
     */
    public static function keep(Collection $attempts): DtrCheckIn
    {
        return $attempts->first(fn (DtrCheckIn $a) => $a->passed())
            ?? $attempts->sortByDesc('face_score')->first();
    }

    /**
     * A check-in photo for the intern's hosting partner (their own site, active or completed
     * deployment; else 403 / 404).
     */
    public function photoForPartner(User $partner, DtrCheckIn $checkIn): StreamedResponse
    {
        $this->dtr->ensurePartnerCanView($partner, $checkIn->deployment);
        $disk = Storage::disk(self::DISK);

        if ($checkIn->photo_path === null || ! $disk->exists($checkIn->photo_path)) {
            throw new NotFoundHttpException('This photo has been deleted.');
        }

        return $disk->response($checkIn->photo_path, 'check-in.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Deletes the check-in photos of deployments closed (or withdrawn) more than
     * gias.check_in.photo_retention_days ago; the attempts, times and statuses stay. Also removes
     * photo folders whose deployment no longer exists (a deleted account cascades the rows, not
     * the files). Returns how many photos were deleted. Scheduled daily (gias:purge-check-in-photos).
     */
    public function purgeExpiredPhotos(): int
    {
        $cutoff = now()->subDays((int) config('gias.check_in.photo_retention_days'));
        $disk = Storage::disk(self::DISK);
        $deleted = 0;

        DtrCheckIn::query()
            ->whereNotNull('photo_path')
            ->whereHas('deployment', fn ($query) => $query
                ->where(fn ($q) => $q->where('status', DeploymentStatus::Closed)->where('closed_at', '<=', $cutoff))
                // No withdrawal timestamp: the placement isn't changed after it's withdrawn.
                ->orWhere(fn ($q) => $q->where('status', DeploymentStatus::Withdrawn)->where('updated_at', '<=', $cutoff)))
            ->chunkById(200, function (Collection $checkIns) use ($disk, &$deleted) {
                $disk->delete($checkIns->pluck('photo_path')->all());
                DtrCheckIn::query()->whereKey($checkIns->pluck('id')->all())->update(['photo_path' => null]);
                $deleted += $checkIns->count();
            });

        foreach ($disk->directories(self::PHOTO_DIR) as $folder) {
            $deploymentId = basename($folder);
            if (! ctype_digit($deploymentId) || ! Deployment::query()->whereKey((int) $deploymentId)->exists()) {
                $deleted += count($disk->files($folder));
                $disk->deleteDirectory($folder);
            }
        }

        return $deleted;
    }

    // Internals

    /**
     * @param  Collection<int, DtrCheckIn>  $attempts
     * @return array<string, mixed>
     */
    private function slotState(string $slot, ?DtrEntry $entry, Collection $attempts): array
    {
        $kept = $entry?->checkInFor($slot);
        $time = $entry?->time($slot);
        $windowEnd = $attempts->isEmpty() ? null : $this->windowEnd($attempts);

        return [
            'slot' => $slot,
            'time' => $time,
            // checked_in: from a photo check-in; manual: typed by hand; null: empty.
            'source' => $time === null ? null : ($kept ? 'check_in' : 'manual'),
            'flags' => $kept?->flags() ?? [],
            'attempts' => $attempts->count(),
            'window_ends_at' => $windowEnd?->toIso8601String(),
            'open' => $time === null && $attempts->isEmpty()
                || ($windowEnd !== null && $this->now()->lessThanOrEqualTo($windowEnd)),
        ];
    }

    /**
     * Attempts of the day per slot, oldest first.
     *
     * @return Collection<string, Collection<int, DtrCheckIn>>
     */
    private function attemptsFor(Deployment $deployment, CarbonImmutable $date): Collection
    {
        return DtrCheckIn::query()
            ->where('deployment_id', $deployment->id)
            ->whereDate('log_date', $date->toDateString())
            ->orderBy('attempted_at')
            ->orderBy('id')
            ->get()
            ->groupBy('slot');
    }

    /**
     * @param  Collection<int, DtrCheckIn>  $attempts
     */
    private function windowEnd(Collection $attempts): CarbonImmutable
    {
        return $attempts->first()->attempted_at->toImmutable()->addMinutes($this->windowMinutes());
    }

    private function ensureSlotOpen(Deployment $deployment, CarbonImmutable $date, string $slot): void
    {
        $attempts = $this->attemptsFor($deployment, $date)->get($slot, collect());
        $entry = $deployment->dtrEntries()->whereDate('log_date', $date->toDateString())->first();

        if ($attempts->isEmpty()) {
            if ($entry?->time($slot) !== null) {
                $this->fail('slot', 'This time is already in your DTR (typed by hand). Edit it in your DTR instead.');
            }

            return;
        }

        if ($this->now()->greaterThan($this->windowEnd($attempts))) {
            $this->fail('slot', "You’ve already checked in for this. Retries are allowed for {$this->windowMinutes()} minutes after the first try.");
        }
    }

    /**
     * The day's times stay in order: AM in < AM out ≤ PM in < PM out, and a departure needs its
     * arrival first.
     */
    private function ensureInOrder(Deployment $deployment, CarbonImmutable $date, string $slot, string $time): void
    {
        $entry = $deployment->dtrEntries()->whereDate('log_date', $date->toDateString())->first();
        $times = [];
        foreach (DtrEntry::TIME_FIELDS as $field) {
            $times[$field] = $field === $slot ? $time : $entry?->time($field);
        }

        $label = ['am_in' => 'AM in', 'am_out' => 'AM out', 'pm_in' => 'PM in', 'pm_out' => 'PM out'];
        if ($slot === 'am_out' && $times['am_in'] === null) {
            $this->fail('slot', 'Check in for AM in first.');
        }
        if ($slot === 'pm_out' && $times['pm_in'] === null) {
            $this->fail('slot', 'Check in for PM in first.');
        }

        $index = array_search($slot, DtrEntry::TIME_FIELDS, true);
        foreach (DtrEntry::TIME_FIELDS as $i => $field) {
            if ($field === $slot || $times[$field] === null) {
                continue;
            }
            // Only AM out and PM in may share a minute (a zero-minute break).
            $strict = ! in_array([$field, $slot], [['am_out', 'pm_in'], ['pm_in', 'am_out']], true);
            $wrong = $i < $index
                ? ($strict ? $times[$field] >= $time : $times[$field] > $time)
                : ($strict ? $times[$field] <= $time : $times[$field] < $time);
            if ($wrong) {
                $this->fail('slot', "It’s {$time}, but your {$label[$field]} is {$times[$field]}. Check the slot you picked.");
            }
        }
    }

    /**
     * The phone's position and its distance (metres) to the partner's pin; nulls when either
     * is missing.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Point|null, 1: int|null}
     */
    private function locate(Deployment $deployment, array $data): array
    {
        if (! isset($data['latitude'], $data['longitude'])) {
            return [null, null];
        }

        $point = Point::makeGeodetic((float) $data['latitude'], (float) $data['longitude']);
        $partner = $deployment->industryPartner;
        if ($partner?->location === null) {
            return [$point, null];
        }

        $metres = DB::selectOne(
            'select ST_Distance(location::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) as metres from industry_partners where id = ?',
            [(float) $data['longitude'], (float) $data['latitude'], $partner->id],
        )->metres;

        return [$point, (int) round((float) $metres)];
    }

    private function ensureReady(User $student, Deployment $deployment, CarbonImmutable $date): FaceEnrolment
    {
        $reason = $this->notReadyReason($student, $deployment, $date);
        if ($reason !== null) {
            $this->fail('check_in', $reason);
        }

        return $this->approvedEnrolment($student);
    }

    private function notReadyReason(User $student, ?Deployment $deployment, CarbonImmutable $date): ?string
    {
        if ($deployment === null) {
            return 'You need an active deployment to check in.';
        }
        if ($this->approvedEnrolment($student) === null) {
            return 'Set up photo check-in first, and wait for your coordinator to approve your selfie.';
        }
        if ($date->toDateString() < $deployment->start_date->toDateString()) {
            return "Your deployment starts on {$deployment->start_date->format('j M Y')}.";
        }

        return $this->dtr->lockReason($deployment, $date);
    }

    private function approvedEnrolment(User $student): ?FaceEnrolment
    {
        return $student->student?->faceEnrolments()
            ->where('status', FaceEnrolmentStatus::Approved)
            ->whereNotNull('embedding')
            ->latest('id')
            ->first();
    }

    private function activeDeployment(User $student, bool $failIfMissing = true): ?Deployment
    {
        $deployment = $student->student?->deployments()
            ->where('status', DeploymentStatus::Active)
            ->with('industryPartner')
            ->latest('start_date')
            ->first();

        if ($deployment === null && $failIfMissing) {
            $this->fail('check_in', 'You need an active deployment to check in.');
        }

        return $deployment;
    }

    private function ensurePhone(?string $userAgent): void
    {
        if ($userAgent === null || ! preg_match(self::PHONE_USER_AGENT, $userAgent)) {
            $this->fail('check_in', 'Photo check-in works on phones only. Open GIAS on your phone.');
        }
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('gias.local_timezone'));
    }

    private function localToday(): CarbonImmutable
    {
        return CarbonImmutable::parse(WeeklyReportService::today());
    }

    private function windowMinutes(): int
    {
        return (int) config('gias.check_in.window_minutes');
    }

    private function challengeSeconds(): int
    {
        return (int) config('gias.check_in.challenge_seconds');
    }

    private function challengeKey(string $token): string
    {
        return 'check-in-challenge:'.hash('sha256', $token);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
