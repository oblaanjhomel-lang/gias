<?php

namespace App\Services;

use App\Enums\AssessmentKind;
use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\AssessmentAttemptReset;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Coordinator / admin view of a program's test results, and resetting (voiding) an attempt.
 * Correct answers are visible here, never on the student side.
 */
class AttemptReviewService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * One row per active student of the program: their current attempt of this kind (any
     * version), or "not started".
     *
     * @return list<array<string, mixed>>
     */
    public function results(User $actor, Assessment $assessment): array
    {
        $this->access->authorize($actor, $assessment->program_id);

        $students = Student::query()
            ->whereHas('user', fn ($q) => $q->where('role', UserRole::Student)
                ->where('status', UserStatus::Active)
                ->where('program_id', $assessment->program_id))
            ->with('user')
            ->get()
            ->sortBy(fn (Student $s) => $s->user->name)
            ->values();

        // The live (non-voided) attempt if any, else the latest voided one.
        $attempts = AssessmentAttempt::query()
            ->whereIn('student_id', $students->modelKeys())
            ->where('kind', $assessment->kind)
            ->with('assessment:id,version')
            ->orderByRaw("case when status = 'voided' then 1 else 0 end")
            ->orderByDesc('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        return $students->map(function (Student $s) use ($attempts) {
            $attempt = $attempts[$s->id] ?? null;

            return [
                'student' => ['id' => $s->user_id, 'name' => $s->user->name, 'student_number' => $s->student_number],
                'status' => $attempt?->status->value ?? 'not_started',
                'attempt' => $attempt ? [
                    'id' => $attempt->id,
                    'version' => $attempt->assessment?->version,
                    'started_at' => $attempt->started_at?->toIso8601String(),
                    'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                    'auto_submitted' => $attempt->auto_submitted,
                    'score_percent' => $attempt->score_percent,
                    'results' => $attempt->results,
                    'void_reason' => $attempt->void_reason,
                ] : null,
            ];
        })->all();
    }

    /**
     * The full review: every question with the student's answer and (skills) the correct one.
     *
     * @return array<string, mixed>
     */
    public function show(User $actor, AssessmentAttempt $attempt): array
    {
        $this->access->authorize($actor, $attempt->program_id);

        $attempt->load(['student.user', 'assessment.items.options', 'assessment.items.skill', 'voidedBy']);
        $answers = $attempt->answers()->get()->keyBy('assessment_item_id');
        $items = $attempt->assessment->items->keyBy('id');

        $list = [];
        foreach ($attempt->item_order as $n => $itemId) {
            $item = $items[$itemId] ?? null;
            if (! $item) {
                continue;
            }
            $answer = $answers[$itemId] ?? null;
            $correct = $item->options->firstWhere('is_correct', true);

            $list[] = [
                'id' => $item->id,
                'number' => $n + 1,
                'prompt' => $item->prompt,
                'skill' => $item->skill?->name,
                'trait' => $item->trait?->value,
                'reverse_keyed' => $item->reverse_keyed,
                'options' => $item->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label, 'is_correct' => $o->is_correct])->all(),
                'chosen_option_id' => $answer?->assessment_option_id,
                'likert' => $answer?->likert,
                'is_correct' => $attempt->kind === AssessmentKind::Skills
                    ? ($answer !== null && $correct !== null && $answer->assessment_option_id === $correct->id)
                    : null,
            ];
        }

        return [
            'id' => $attempt->id,
            'kind' => $attempt->kind->value,
            'status' => $attempt->status->value,
            'version' => $attempt->assessment->version,
            'student' => ['id' => $attempt->student->user_id, 'name' => $attempt->student->user->name],
            'started_at' => $attempt->started_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'auto_submitted' => $attempt->auto_submitted,
            'consent_at' => $attempt->consent_at?->toIso8601String(),
            'score_percent' => $attempt->score_percent,
            'results' => $attempt->results,
            'voided' => $attempt->status === AttemptStatus::Voided ? [
                'by' => $attempt->voidedBy?->name,
                'at' => $attempt->voided_at?->toIso8601String(),
                'reason' => $attempt->void_reason,
            ] : null,
            'items' => $list,
        ];
    }

    /**
     * Voids the attempt (with a logged reason) and removes the skill levels it produced. The
     * student may then start again on the CURRENT published version. Returns the review.
     *
     * @return array<string, mixed>
     */
    public function reset(User $actor, AssessmentAttempt $attempt, string $reason): array
    {
        $this->access->authorize($actor, $attempt->program_id);

        if ($attempt->status === AttemptStatus::Voided) {
            abort(409, 'This attempt was already reset.');
        }

        DB::transaction(function () use ($actor, $attempt, $reason) {
            $attempt->update([
                'status' => AttemptStatus::Voided,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);
            DB::table('student_skill')->where('assessment_attempt_id', $attempt->id)->delete();
        });

        Log::info('Assessment attempt reset', [
            'attempt_id' => $attempt->id,
            'student_id' => $attempt->student_id,
            'kind' => $attempt->kind->value,
            'by_user_id' => $actor->id,
            'reason' => $reason,
        ]);

        AssessmentAttemptReset::dispatch($attempt);

        return $this->show($actor, $attempt->refresh());
    }
}
