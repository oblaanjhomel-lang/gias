<?php

namespace App\Services;

use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Enums\PlacementMethod;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A student taking their program's skills assessment (Module 5R). ONE attempt per student; it
 * autosaves and can be resumed. Items and options are shuffled per student (seeded) and the
 * order is stored, so it stays the same on every visit. A time limit is enforced here
 * (expires_at): an expired attempt is finalized with the answers so far.
 * Scoring: per skill correct/total → percent → level by the version's bands; unanswered = wrong.
 */
class AttemptService
{
    public const LEVEL_LABELS = [0 => 'None', 1 => 'Beginner', 2 => 'Intermediate', 3 => 'Advanced'];

    /**
     * Is a test published for my program, and my attempt (if any).
     *
     * @return array{available: bool, assessment: array<string, mixed>|null, attempt: array<string, mixed>|null}
     */
    public function overview(User $studentUser): array
    {
        $published = $this->published($studentUser->program_id);
        $attempt = $this->liveAttempt($this->student($studentUser));
        if ($attempt) {
            $attempt = $this->finalizeIfExpired($attempt);
        }

        return [
            // Random-draw programs place without a skills test.
            'required' => $this->required($studentUser),
            'available' => $published !== null && $this->required($studentUser),
            'assessment' => $published ? $this->assessmentBrief($published) : null,
            'attempt' => $attempt ? $this->attemptBrief($attempt) : null,
        ];
    }

    /**
     * Starts the student's ONLY attempt and returns it as current() does.
     *
     * @return array<string, mixed>
     */
    public function start(User $studentUser): array
    {
        $student = $this->student($studentUser);
        if (! $this->required($studentUser)) {
            abort(409, 'Your program places students by random draw, so there’s no skills test to take.');
        }
        $assessment = $this->published($studentUser->program_id);
        if (! $assessment) {
            abort(404, 'Your program’s skills assessment is not available yet.');
        }
        if ($this->liveAttempt($student)) {
            abort(409, 'You already have a skills assessment attempt. It can be taken once.');
        }

        $items = $assessment->items()->with('options')->get();
        $randomizer = new Randomizer(new Mt19937(random_int(1, PHP_INT_MAX)));
        $itemOrder = $randomizer->shuffleArray($items->pluck('id')->all());
        $optionOrder = [];
        foreach ($items as $item) {
            $optionOrder[(string) $item->id] = $randomizer->shuffleArray($item->options->pluck('id')->all());
        }

        try {
            $attempt = AssessmentAttempt::create([
                'assessment_id' => $assessment->id,
                'student_id' => $student->id,
                'program_id' => $assessment->program_id,
                'status' => AttemptStatus::InProgress,
                'started_at' => now(),
                'expires_at' => $assessment->time_limit_minutes ? now()->addMinutes($assessment->time_limit_minutes) : null,
                'item_order' => $itemOrder,
                'option_order' => (object) $optionOrder,
            ]);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'You already have a skills assessment attempt. It can be taken once.');
        }

        return $this->current($studentUser, $attempt);
    }

    /**
     * The attempt in the student's order, WITHOUT correct answers.
     *
     * @return array<string, mixed>
     */
    public function current(User $studentUser, AssessmentAttempt $attempt): array
    {
        $this->own($studentUser, $attempt);
        $attempt = $this->finalizeIfExpired($attempt);

        $assessment = $attempt->assessment()->with('items.options')->first();
        $items = $assessment->items->keyBy('id');
        $answers = $attempt->answers()->get()->keyBy('assessment_item_id');
        $optionOrder = $attempt->option_order ?? [];

        $list = [];
        foreach ($attempt->item_order as $n => $itemId) {
            /** @var AssessmentItem|null $item */
            $item = $items[$itemId] ?? null;
            if (! $item) {
                continue;
            }
            $options = $item->options->keyBy('id');

            $list[] = [
                'id' => $item->id,
                'number' => $n + 1,
                'prompt' => $item->prompt,
                'options' => array_values(array_filter(array_map(
                    fn (int $id) => isset($options[$id]) ? ['id' => $id, 'label' => $options[$id]->label] : null,
                    $optionOrder[(string) $item->id] ?? [],
                ))),
                'answer' => isset($answers[$itemId]) ? ['option_id' => $answers[$itemId]->assessment_option_id] : null,
            ];
        }

        return [
            'attempt' => $this->attemptBrief($attempt),
            'assessment' => $this->assessmentBrief($assessment),
            'items' => $list,
        ];
    }

    /**
     * Saves (upserts) one answer.
     *
     * @return array{item_id: int, answered: int, total: int, remaining_seconds: int|null}
     */
    public function answer(User $studentUser, AssessmentAttempt $attempt, int $itemId, int $optionId): array
    {
        $this->own($studentUser, $attempt);
        $this->ensureOpen($attempt);

        if (! in_array($itemId, array_map('intval', $attempt->item_order), true)) {
            throw ValidationException::withMessages(['item_id' => 'This question isn’t part of your test.']);
        }
        $allowed = array_map('intval', ($attempt->option_order ?? [])[(string) $itemId] ?? []);
        if (! in_array($optionId, $allowed, true)) {
            throw ValidationException::withMessages(['option_id' => 'Choose one of this question’s options.']);
        }

        AssessmentAnswer::query()->upsert(
            [[
                'assessment_attempt_id' => $attempt->id,
                'assessment_item_id' => $itemId,
                'assessment_option_id' => $optionId,
                'answered_at' => now(),
            ]],
            ['assessment_attempt_id', 'assessment_item_id'],
            ['assessment_option_id', 'answered_at'],
        );

        return [
            'item_id' => $itemId,
            'answered' => $attempt->answers()->count(),
            'total' => count($attempt->item_order),
            'remaining_seconds' => $this->remainingSeconds($attempt),
        ];
    }

    /**
     * @return array{attempt: array<string, mixed>, results: array<string, mixed>|null}
     */
    public function submit(User $studentUser, AssessmentAttempt $attempt): array
    {
        $this->own($studentUser, $attempt);
        $this->ensureOpen($attempt);

        $attempt = $this->finalize($attempt, auto: false);

        return [
            'attempt' => $this->attemptBrief($attempt),
            'results' => $this->results($studentUser),
        ];
    }

    /**
     * Scores and closes an in-progress attempt. Idempotent: a finished attempt is returned as is.
     */
    public function finalize(AssessmentAttempt $attempt, bool $auto): AssessmentAttempt
    {
        return DB::transaction(function () use ($attempt, $auto) {
            /** @var AssessmentAttempt $locked */
            $locked = AssessmentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== AttemptStatus::InProgress) {
                return $locked;
            }

            $assessment = $locked->assessment()->with(['items.options', 'items.skill'])->first();
            [$results, $overall] = $this->score($assessment, $locked->answers()->get()->keyBy('assessment_item_id')->all());
            $this->replaceStudentSkills($locked, $results);

            $locked->update([
                'status' => AttemptStatus::Submitted,
                'submitted_at' => $auto && $locked->expires_at ? $locked->expires_at : now(),
                'auto_submitted' => $auto,
                'results' => $results,
                'score_percent' => $overall,
            ]);

            return $locked;
        });
    }

    /**
     * Finalizes every in-progress attempt whose time ran out (scheduled every 5 minutes).
     */
    public function closeExpired(): int
    {
        $closed = 0;
        AssessmentAttempt::query()
            ->where('status', AttemptStatus::InProgress)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get()
            ->each(function (AssessmentAttempt $attempt) use (&$closed) {
                $this->finalize($attempt, auto: true);
                $closed++;
            });

        return $closed;
    }

    /**
     * The student's own skill levels and overall %. Never answers or per-item marks.
     *
     * @return array{submitted_at: string|null, auto_submitted: bool, score_percent: float|null, results: list<array<string, mixed>>}|null
     */
    public function results(User $studentUser): ?array
    {
        $attempt = $this->liveAttempt($this->student($studentUser));
        if ($attempt) {
            $attempt = $this->finalizeIfExpired($attempt);
        }
        if (! $attempt || $attempt->status !== AttemptStatus::Submitted) {
            return null;
        }

        return [
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'auto_submitted' => $attempt->auto_submitted,
            'score_percent' => $attempt->score_percent,
            'results' => array_map(fn (array $r) => [
                'skill_id' => $r['skill_id'], 'name' => $r['name'], 'percent' => $r['percent'],
                'level' => $r['level'], 'level_label' => self::LEVEL_LABELS[$r['level']],
            ], $attempt->results ?? []),
        ];
    }

    // ---- Scoring (pure) ----

    /**
     * 0 none, 1 beginner, 2 intermediate, 3 advanced, using the version's bands.
     */
    public static function levelFor(float $percent, int $beginnerMin, int $intermediateMin, int $advancedMin): int
    {
        return match (true) {
            $percent >= $advancedMin => 3,
            $percent >= $intermediateMin => 2,
            $percent >= $beginnerMin => 1,
            default => 0,
        };
    }

    /**
     * @param  array<int, AssessmentAnswer>  $answers  item id => answer
     * @return array{0: list<array{skill_id: int, name: string, correct: int, total: int, percent: float, level: int}>, 1: float}
     */
    private function score(Assessment $assessment, array $answers): array
    {
        $perSkill = [];
        $correctTotal = 0;
        foreach ($assessment->items as $item) {
            $key = (int) $item->skill_id;
            $perSkill[$key] ??= ['skill_id' => $key, 'name' => $item->skill?->name ?? '', 'correct' => 0, 'total' => 0];
            $perSkill[$key]['total']++;

            $chosen = $answers[$item->id]->assessment_option_id ?? null;
            $right = $item->options->firstWhere('is_correct', true)?->id;
            if ($chosen !== null && $chosen === $right) {
                $perSkill[$key]['correct']++;
                $correctTotal++;
            }
        }

        $results = [];
        foreach ($perSkill as $row) {
            $percent = round($row['correct'] / $row['total'] * 100, 2);
            $results[] = $row + [
                'percent' => $percent,
                'level' => self::levelFor($percent, $assessment->beginner_min, $assessment->intermediate_min, $assessment->advanced_min),
            ];
        }
        usort($results, fn (array $a, array $b) => $a['name'] <=> $b['name']);

        $count = $assessment->items->count();

        return [$results, $count > 0 ? round($correctTotal / $count * 100, 2) : 0.0];
    }

    /**
     * The student's levels now come from this attempt only (levels ≥ 1, this program's skills).
     *
     * @param  list<array{skill_id: int, level: int}>  $results
     */
    private function replaceStudentSkills(AssessmentAttempt $attempt, array $results): void
    {
        DB::table('student_skill')->where('student_id', $attempt->student_id)->delete();

        $programSkills = Skill::query()->where('program_id', $attempt->program_id)->pluck('id')->all();
        $rows = [];
        foreach ($results as $r) {
            if ($r['level'] >= 1 && in_array($r['skill_id'], $programSkills, true)) {
                $rows[] = [
                    'student_id' => $attempt->student_id,
                    'skill_id' => $r['skill_id'],
                    'level' => $r['level'],
                    'assessment_attempt_id' => $attempt->id,
                ];
            }
        }
        if ($rows !== []) {
            DB::table('student_skill')->insert($rows);
        }
    }

    // ---- Helpers ----

    private function published(?int $programId): ?Assessment
    {
        if ($programId === null) {
            return null;
        }

        return Assessment::query()
            ->where('program_id', $programId)
            ->where('status', AssessmentStatus::Published)
            ->withCount('items')
            ->first();
    }

    private function liveAttempt(Student $student): ?AssessmentAttempt
    {
        return $student->assessmentAttempts()->where('status', '<>', AttemptStatus::Voided)->first();
    }

    private function finalizeIfExpired(AssessmentAttempt $attempt): AssessmentAttempt
    {
        if ($attempt->status === AttemptStatus::InProgress && $attempt->isExpired()) {
            return $this->finalize($attempt, auto: true);
        }

        return $attempt;
    }

    /**
     * In progress and not expired. An expired attempt is finalized first, then 409.
     */
    private function ensureOpen(AssessmentAttempt $attempt): void
    {
        if ($attempt->status === AttemptStatus::InProgress && $attempt->isExpired()) {
            $this->finalize($attempt, auto: true);
            abort(409, 'Time is up. Your test was submitted automatically with the answers you saved.');
        }
        if ($attempt->status !== AttemptStatus::InProgress) {
            abort(409, 'This test has already been submitted.');
        }
    }

    private function own(User $studentUser, AssessmentAttempt $attempt): void
    {
        if ($attempt->student_id !== $this->student($studentUser)->id) {
            throw new AuthorizationException('This isn’t your test.');
        }
    }

    private function remainingSeconds(AssessmentAttempt $attempt): ?int
    {
        if ($attempt->expires_at === null || $attempt->status !== AttemptStatus::InProgress) {
            return null;
        }

        return max(0, (int) now()->diffInSeconds($attempt->expires_at, false));
    }

    /**
     * @return array<string, mixed>
     */
    private function assessmentBrief(Assessment $assessment): array
    {
        return [
            'id' => $assessment->id,
            'version' => $assessment->version,
            'title' => $assessment->title,
            'instructions' => $assessment->instructions,
            'time_limit_minutes' => $assessment->time_limit_minutes,
            'item_count' => $assessment->items_count ?? $assessment->items()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attemptBrief(AssessmentAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'status' => $attempt->status->value,
            'started_at' => $attempt->started_at?->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'auto_submitted' => $attempt->auto_submitted,
            'remaining_seconds' => $this->remainingSeconds($attempt),
            'answered' => $attempt->answers()->count(),
            'total' => count($attempt->item_order ?? []),
        ];
    }

    private function student(User $studentUser): Student
    {
        return $studentUser->student()->firstOrFail();
    }

    /** Whether the student's program uses the skills test (not for a random-draw program). */
    private function required(User $studentUser): bool
    {
        return $studentUser->program?->placement_method !== PlacementMethod::RandomDraw;
    }
}
