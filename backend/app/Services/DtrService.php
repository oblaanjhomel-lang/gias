<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\UserRole;
use App\Enums\WeeklyReportStatus;
use App\Events\DtrDayFlagged;
use App\Models\Deployment;
use App\Models\DtrCheckIn;
use App\Models\DtrEntry;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Revision R5: the Daily Time Record. A student logs one entry per day (AM / PM arrival and
 * departure) on their own deployment; the server finds or creates the draft weekly report of the
 * week containing the date (Module 6 week periods) and keeps its total_hours equal to the sum of
 * the week's entries. The partner still countersigns the whole week.
 *
 * Rules (the pairs and their order are checked by SaveDtrEntryRequest):
 *  - log_date between the deployment's start_date and today (local calendar): else 422
 *  - minutes = (am_out − am_in) + (pm_out − pm_in), at most gias.dtr.max_minutes_per_day: else 422
 *  - an ACTIVE deployment takes entries for any week still draft / returned; a COMPLETED one only
 *    for a week that was RETURNED (e.g. unlocked by Revision R3); closed / withdrawn: 422
 *  - the week's report is submitted or signed: 409
 *  - late_entry when created more than gias.dtr.late_entry_days after log_date (never blocks)
 *
 * Optional daily verification by the hosting partner, on top of the weekly countersignature:
 *  - verify one or more days: the student can no longer change or clear them (409) until the
 *    partner undoes it; flag a day with a note: the student fixes it (saving clears the flag) and
 *    the week can't be submitted while a day is flagged (422)
 *  - a countersigned week counts as verified; its days can't be verified, undone or flagged (409)
 *
 * Photo check-in fills one slot with the server's time (recordCheckIn) and links the attempt.
 * Changing that time by hand turns the slot into a manual entry ("No photo").
 */
class DtrService
{
    public function __construct(private readonly WeeklyReportService $reports) {}

    // Student

    /**
     * Create or update the entry for a date (upsert by date).
     *
     * @param  array{date: string, am_in?: string|null, am_out?: string|null, pm_in?: string|null, pm_out?: string|null, remarks?: string|null}  $data
     */
    public function upsertEntry(User $studentUser, array $data): DtrEntry
    {
        $deployment = $this->studentDeployment($studentUser);
        $date = CarbonImmutable::parse($data['date']);
        $this->ensureDateInRange($deployment, $date);

        $times = [];
        foreach (DtrEntry::TIME_FIELDS as $field) {
            $times[$field] = filled($data[$field] ?? null) ? $data[$field] : null;
        }
        $minutes = self::minutes($times);
        $max = (int) config('gias.dtr.max_minutes_per_day');
        if ($minutes > $max) {
            $this->fail('minutes', sprintf('A day can have at most %s hours (this one has %s).', self::hours($max), self::hours($minutes)));
        }

        $entry = DB::transaction(function () use ($deployment, $date, $times, $minutes, $data) {
            $report = $this->editableWeek($deployment, $date, createIfMissing: true);

            $entry = DtrEntry::query()
                ->where('deployment_id', $deployment->id)
                ->whereDate('log_date', $date->toDateString())
                ->lockForUpdate()
                ->first();

            $this->ensureNotVerified($entry);

            $entry ??= new DtrEntry([
                'deployment_id' => $deployment->id,
                'log_date' => $date->toDateString(),
                'late_entry' => self::isLate($date),
            ]);
            // A checked-in time edited (or cleared) by hand is no longer backed by the photo.
            foreach (DtrEntry::TIME_FIELDS as $slot) {
                if ($entry->time($slot) !== $times[$slot]) {
                    $entry->setAttribute("{$slot}_check_in_id", null);
                }
            }

            $entry->fill($times + [
                'weekly_report_id' => $report->id,
                'minutes' => $minutes,
                'remarks' => filled($data['remarks'] ?? null) ? trim($data['remarks']) : null,
                'flag_note' => null,
                'flagged_at' => null,
                'flagged_by' => null,
            ])->save();

            $this->reports->recomputeTotal($report);

            return $entry;
        });

        return $entry->load(['weeklyReport', 'deployment']);
    }

    /**
     * Photo check-in: put the kept attempt's (server) time in its slot and link the attempt.
     * Same locks as a manual entry: the week must be open and the day not verified by the partner.
     * The order of the day's times is checked by CheckInService before the attempt is stored.
     */
    public function recordCheckIn(Deployment $deployment, DtrCheckIn $kept): DtrEntry
    {
        $date = CarbonImmutable::parse($kept->log_date->toDateString());

        return DB::transaction(function () use ($deployment, $date, $kept) {
            $report = $this->editableWeek($deployment, $date, createIfMissing: true);

            $entry = DtrEntry::query()
                ->where('deployment_id', $deployment->id)
                ->whereDate('log_date', $date->toDateString())
                ->lockForUpdate()
                ->first();

            $this->ensureNotVerified($entry);

            $entry ??= new DtrEntry([
                'deployment_id' => $deployment->id,
                'log_date' => $date->toDateString(),
                'late_entry' => false,
            ]);
            $entry->setAttribute($kept->slot, $kept->localTime());
            $entry->setAttribute("{$kept->slot}_check_in_id", $kept->id);

            $times = [];
            foreach (DtrEntry::TIME_FIELDS as $field) {
                $times[$field] = $entry->time($field);
            }
            $entry->fill(['weekly_report_id' => $report->id, 'minutes' => self::minutes($times)])->save();

            $this->reports->recomputeTotal($report);

            return $entry;
        });
    }

    /**
     * Whether the student could change this day right now (open week, day not verified), as a
     * message, or null when they can. Photo check-in asks before taking an attempt.
     */
    public function lockReason(Deployment $deployment, CarbonImmutable $date): ?string
    {
        try {
            DB::transaction(function () use ($deployment, $date) {
                $this->editableWeek($deployment, $date, createIfMissing: false);
            });
        } catch (NotFoundHttpException) {
            // No report yet: the week is open.
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        } catch (HttpException $e) {
            return $e->getMessage();
        }

        $entry = $deployment->dtrEntries()->whereDate('log_date', $date->toDateString())->first();

        return $entry?->verified_at !== null
            ? "Your supervisor already verified {$date->format('j M Y')}, so it’s locked."
            : null;
    }

    public function deleteEntry(User $studentUser, string $date): void
    {
        $deployment = $this->studentDeployment($studentUser);
        $day = CarbonImmutable::parse($date);

        DB::transaction(function () use ($deployment, $day) {
            $entry = DtrEntry::query()
                ->where('deployment_id', $deployment->id)
                ->whereDate('log_date', $day->toDateString())
                ->lockForUpdate()
                ->first();

            if (! $entry) {
                throw new NotFoundHttpException('There is no DTR entry for that day.');
            }

            $report = $this->editableWeek($deployment, $day, createIfMissing: false);
            $this->ensureNotVerified($entry);
            $entry->delete();
            $this->reports->recomputeTotal($report);
        });
    }

    /**
     * GET /api/student/dtr?week=N or ?month=YYYY-MM on the student's own (active or latest) deployment.
     *
     * @param  array{week?: int|string|null, month?: string|null}  $query
     * @return array{entries: Collection<int, DtrEntry>, meta: array<string, mixed>}
     */
    public function forStudent(User $studentUser, array $query): array
    {
        $deployment = $this->studentDeployment($studentUser, forReading: true);

        if (isset($query['week'])) {
            return $this->entriesForWeek($deployment, (int) $query['week']);
        }

        return $this->monthlyDtr($deployment, ...self::parseMonth($query['month'] ?? null));
    }

    /** The student's active (or latest) deployment, for reading their DTR; 404 if never placed. */
    public function readableDeploymentOf(User $studentUser): Deployment
    {
        return $this->studentDeployment($studentUser, forReading: true);
    }

    /**
     * One week's entries, its report, and whether the student can still log days in it.
     *
     * @return array{entries: Collection<int, DtrEntry>, meta: array<string, mixed>}
     */
    public function entriesForWeek(Deployment $deployment, int $week): array
    {
        [$start, $end] = WeeklyReportService::periodFor($deployment->start_date, $week);
        $report = $deployment->weeklyReports()->where('week_number', $week)->first();
        $entries = $this->entriesBetween($deployment, $start, $end);

        return [
            'entries' => $entries,
            'meta' => [
                'week' => [
                    'week_number' => $week,
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                ],
                'report' => $report ? [
                    'id' => $report->id,
                    'status' => $report->status->value,
                    'total_hours' => (float) $report->total_hours,
                    'return_note' => $report->return_note,
                ] : null,
                'editable' => $this->weekIsEditable($deployment, $report),
            ] + $this->deploymentMeta($deployment),
        ];
    }

    /**
     * A calendar month of entries with its summary (days logged, total hours, late entries).
     *
     * @return array{entries: Collection<int, DtrEntry>, meta: array<string, mixed>}
     */
    public function monthlyDtr(Deployment $deployment, int $year, int $month): array
    {
        $first = CarbonImmutable::create($year, $month, 1);
        $entries = $this->entriesBetween($deployment, $first, $first->endOfMonth());

        return [
            'entries' => $entries,
            'meta' => ['month' => $first->format('Y-m')] + self::summary($entries) + $this->deploymentMeta($deployment),
        ];
    }

    /**
     * Coordinator / admin monitoring (the route checks DeploymentPolicy::view).
     *
     * @return array{entries: Collection<int, DtrEntry>, meta: array<string, mixed>}
     */
    public function forMonitoring(Deployment $deployment, ?string $month): array
    {
        return $this->monthlyDtr($deployment, ...self::parseMonth($month));
    }

    /**
     * Days logged, total hours and late entries for a month: the GIAS Assistant's DTR summary.
     *
     * @return array{month: string, days_logged: int, total_hours: float, late_entries: int}
     */
    public function monthSummary(Deployment $deployment, string $month): array
    {
        $result = $this->monthlyDtr($deployment, ...self::parseMonth($month));

        return ['month' => $result['meta']['month']] + self::summary($result['entries']);
    }

    // Partner

    /**
     * The hosting partner may read an intern's DTR only while the deployment is active or
     * completed; afterwards it is gone from their account (404). Another site: 403.
     */
    public function ensurePartnerCanView(User $partnerUser, Deployment $deployment): void
    {
        if ($partnerUser->role !== UserRole::Partner || $deployment->industryPartner?->user_id !== $partnerUser->id) {
            throw new AccessDeniedHttpException('This intern isn’t deployed at your site.');
        }
        if (! $deployment->status->isVisibleToPartner()) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Days the partner can still verify or flag: entries in a not-yet-countersigned week of their
     * active interns (optionally one deployment), oldest first per intern, with counts. Days
     * verified by photo check-in (every time from a verified check-in) are left out, so the partner
     * sees only the exceptions: times typed by hand (no photo) and flagged check-ins. A day the
     * partner verified or flagged themselves stays, so they can undo it.
     *
     * @return array{entries: Collection<int, DtrEntry>, meta: array{pending: int, flagged: int, verified: int, photo_verified: int}}
     */
    public function openDaysForPartner(User $partnerUser, ?int $deploymentId): array
    {
        $entries = DtrEntry::query()
            ->whereHas('deployment', fn ($query) => $query
                ->where('status', DeploymentStatus::Active)
                ->whereHas('industryPartner', fn ($partner) => $partner->where('user_id', $partnerUser->id)))
            ->whereHas('weeklyReport', fn ($query) => $query->where('status', '!=', WeeklyReportStatus::Signed))
            ->when($deploymentId, fn ($query) => $query->where('deployment_id', $deploymentId))
            ->with(['weeklyReport', 'deployment.student.user', ...DtrEntry::CHECK_IN_RELATIONS])
            ->orderBy('deployment_id')
            ->orderBy('log_date')
            ->get();

        [$byPhoto, $entries] = $entries->partition(
            fn (DtrEntry $entry) => $entry->verified_at === null && $entry->flagged_at === null && $entry->photoVerified(),
        );
        $entries = $entries->values();
        $byState = $entries->countBy(fn (DtrEntry $entry) => $entry->verification());

        return [
            'entries' => $entries,
            'meta' => [
                'pending' => $byState[DtrEntry::PENDING] ?? 0,
                'flagged' => $byState[DtrEntry::FLAGGED] ?? 0,
                'verified' => $byState[DtrEntry::VERIFIED] ?? 0,
                'photo_verified' => $byPhoto->count(),
            ],
        ];
    }

    /**
     * Verify one or more logged days (clears their flags). Already verified days keep their
     * original verification. A day with no entry: 422; a countersigned week: 409.
     *
     * @param  list<string>  $dates  Y-m-d
     * @return Collection<int, DtrEntry>
     */
    public function verifyDays(User $partnerUser, Deployment $deployment, array $dates): Collection
    {
        $this->ensurePartnerCanView($partnerUser, $deployment);

        return DB::transaction(function () use ($partnerUser, $deployment, $dates) {
            $entries = $deployment->dtrEntries()
                ->whereIn('log_date', $dates)
                ->with('weeklyReport')
                ->lockForUpdate()
                ->get();

            $found = $entries->map(fn (DtrEntry $entry) => $entry->log_date->toDateString())->all();
            $missing = array_values(array_diff($dates, $found));
            if ($missing !== []) {
                $this->fail('dates', 'There is no DTR entry for '.CarbonImmutable::parse($missing[0])->format('j M Y').'.');
            }

            foreach ($entries as $entry) {
                $this->ensureWeekNotSigned($entry);
                $entry->fill(['flag_note' => null, 'flagged_at' => null, 'flagged_by' => null]);
                if ($entry->verified_at === null) {
                    $entry->fill(['verified_at' => now(), 'verified_by' => $partnerUser->id]);
                }
                $entry->save();
                $entry->setRelation('deployment', $deployment);
            }

            return $entries;
        });
    }

    /** Take back a day's verification, so the student can change it again. Countersigned week: 409. */
    public function unverifyDay(User $partnerUser, Deployment $deployment, string $date): DtrEntry
    {
        return $this->partnerUpdate($partnerUser, $deployment, $date, [
            'verified_at' => null,
            'verified_by' => null,
        ]);
    }

    /**
     * Ask the student to fix a day; removes any verification and notifies the student (also when
     * the note is edited). Countersigned week: 409.
     */
    public function flagDay(User $partnerUser, Deployment $deployment, string $date, string $note): DtrEntry
    {
        $entry = $this->partnerUpdate($partnerUser, $deployment, $date, [
            'verified_at' => null,
            'verified_by' => null,
            'flag_note' => trim($note),
            'flagged_at' => now(),
            'flagged_by' => $partnerUser->id,
        ]);
        DtrDayFlagged::dispatch($entry);

        return $entry;
    }

    // Helpers

    /**
     * Minutes worked from HH:MM pairs (either pair may be null).
     *
     * @param  array<string, string|null>  $times
     */
    public static function minutes(array $times): int
    {
        $toMinutes = function (?string $time): ?int {
            if ($time === null) {
                return null;
            }
            [$h, $m] = array_map('intval', explode(':', $time));

            return $h * 60 + $m;
        };

        $total = 0;
        foreach ([['am_in', 'am_out'], ['pm_in', 'pm_out']] as [$in, $out]) {
            $from = $toMinutes($times[$in] ?? null);
            $to = $toMinutes($times[$out] ?? null);
            if ($from !== null && $to !== null) {
                $total += max(0, $to - $from);
            }
        }

        return $total;
    }

    /** More than gias.dtr.late_entry_days calendar days after the day it records. */
    public static function isLate(CarbonImmutable $logDate): bool
    {
        $today = CarbonImmutable::parse(WeeklyReportService::today());

        return $logDate->startOfDay()->diffInDays($today, false) > (int) config('gias.dtr.late_entry_days');
    }

    /**
     * @return array{0: int, 1: int} year, month (default: this month on the local calendar)
     */
    public static function parseMonth(?string $month): array
    {
        $date = $month
            ? CarbonImmutable::createFromFormat('!Y-m', $month)
            : CarbonImmutable::parse(WeeklyReportService::today());

        return [(int) $date->year, (int) $date->month];
    }

    /**
     * @param  Collection<int, DtrEntry>  $entries
     * @return array{days_logged: int, total_hours: float, late_entries: int}
     */
    public static function summary(Collection $entries): array
    {
        return [
            'days_logged' => $entries->count(),
            'total_hours' => round($entries->sum('minutes') / 60, 2),
            'late_entries' => $entries->where('late_entry', true)->count(),
        ];
    }

    /**
     * The student's deployment for the DTR: the active one, else the latest. Writing needs an
     * active one, or a completed one (only its returned weeks can change).
     */
    private function studentDeployment(User $studentUser, bool $forReading = false): Deployment
    {
        $deployment = $studentUser->student?->deployments()
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        if (! $deployment) {
            if ($forReading) {
                throw new NotFoundHttpException('You haven’t been placed yet. Your OJT Coordinator will assign your Industry Partner.');
            }
            $this->fail('deployment', 'You need an active deployment to keep a Daily Time Record.');
        }
        if (! $forReading) {
            DeploymentClosureService::ensureNotClosed($deployment);
            if (! in_array($deployment->status, [DeploymentStatus::Active, DeploymentStatus::Completed], true)) {
                $this->fail('deployment', 'This deployment is no longer active.');
            }
        }

        return $deployment;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function partnerUpdate(User $partnerUser, Deployment $deployment, string $date, array $changes): DtrEntry
    {
        $this->ensurePartnerCanView($partnerUser, $deployment);

        return DB::transaction(function () use ($deployment, $date, $changes) {
            $entry = $deployment->dtrEntries()
                ->whereDate('log_date', $date)
                ->with('weeklyReport')
                ->lockForUpdate()
                ->first();

            if (! $entry) {
                throw new NotFoundHttpException('There is no DTR entry for that day.');
            }
            $this->ensureWeekNotSigned($entry);
            $entry->fill($changes)->save();

            return $entry->setRelation('deployment', $deployment);
        });
    }

    private function ensureWeekNotSigned(DtrEntry $entry): void
    {
        if ($entry->weeklyReport->status === WeeklyReportStatus::Signed) {
            abort(409, "Week {$entry->weeklyReport->week_number} is already countersigned, so its days are verified.");
        }
    }

    /** The partner verified this day: the student can't change or clear it (409). */
    private function ensureNotVerified(?DtrEntry $entry): void
    {
        if ($entry?->verified_at !== null) {
            abort(409, "Your supervisor verified {$entry->log_date->format('j M Y')}, so it’s locked. Ask them to undo the verification if it needs a correction.");
        }
    }

    private function ensureDateInRange(Deployment $deployment, CarbonImmutable $date): void
    {
        $day = $date->toDateString();
        if ($day < $deployment->start_date->toDateString()) {
            $this->fail('date', "Your deployment started on {$deployment->start_date->format('j M Y')}. You can’t log days before it.");
        }
        if ($day > WeeklyReportService::today()) {
            $this->fail('date', 'You can’t log a day that hasn’t happened yet.');
        }
    }

    /**
     * The (locked) report of the week containing $date, if the student may change its entries.
     * Active deployment: created as a draft when missing. Completed: only a returned week.
     * Submitted / signed: 409.
     */
    private function editableWeek(Deployment $deployment, CarbonImmutable $date, bool $createIfMissing): WeeklyReport
    {
        $week = intdiv((int) $deployment->start_date->toImmutable()->startOfDay()->diffInDays($date->startOfDay()), 7) + 1;

        $report = WeeklyReport::query()
            ->where('deployment_id', $deployment->id)
            ->where('week_number', $week)
            ->lockForUpdate()
            ->first();

        if ($report && ! $report->status->isEditable()) {
            abort(409, "Week {$week} is {$report->status->value}, so its DTR is locked. It can change again only if it’s returned to you.");
        }

        if ($deployment->status === DeploymentStatus::Completed && $report?->status !== WeeklyReportStatus::Returned) {
            $this->fail('deployment', 'This deployment is completed; only a week returned for correction can still change.');
        }

        if (! $report) {
            if (! $createIfMissing) {
                throw new NotFoundHttpException('There is no DTR entry for that day.');
            }
            [$start, $end] = WeeklyReportService::periodFor($deployment->start_date, $week);
            $report = WeeklyReport::create([
                'deployment_id' => $deployment->id,
                'week_number' => $week,
                'period_start' => $start,
                'period_end' => $end,
                'total_hours' => 0,
                'status' => WeeklyReportStatus::Draft,
            ]);
        }

        return $report;
    }

    private function weekIsEditable(Deployment $deployment, ?WeeklyReport $report): bool
    {
        return match ($deployment->status) {
            DeploymentStatus::Active => $report === null || $report->status->isEditable(),
            DeploymentStatus::Completed => $report?->status === WeeklyReportStatus::Returned,
            default => false,
        };
    }

    /**
     * @return Collection<int, DtrEntry>
     */
    private function entriesBetween(Deployment $deployment, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $deployment->dtrEntries()
            ->whereBetween('log_date', [$from->toDateString(), $to->toDateString()])
            ->with(['weeklyReport', ...DtrEntry::CHECK_IN_RELATIONS])
            ->orderBy('log_date')
            ->get()
            ->each(fn (DtrEntry $e) => $e->setRelation('deployment', $deployment));
    }

    /**
     * @return array{deployment_id: int, deployment_status: string, start_date: string, end_date: string|null, today: string}
     */
    private function deploymentMeta(Deployment $deployment): array
    {
        return [
            'deployment_id' => $deployment->id,
            'deployment_status' => $deployment->status->value,
            'start_date' => $deployment->start_date->toDateString(),
            'end_date' => $deployment->end_date?->toDateString(),
            'today' => WeeklyReportService::today(),
        ];
    }

    private static function hours(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
