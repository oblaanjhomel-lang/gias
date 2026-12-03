<?php

namespace Tests\Concerns;

use App\Enums\AssessmentStatus;
use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Models\Program;

/**
 * Real Module 5R tests built straight on the models (the builder API has its own tests).
 * Skills questions have 4 options; option 1 (position 1) is the correct one.
 */
trait BuildsAssessmentFixtures
{
    /**
     * @param  array<string, int>  $questionsPerSkill  skill code (BuildsRecommendationFixtures) => number of questions
     */
    protected function skillsTest(Program $program, array $questionsPerSkill, ?int $timeLimit = null, AssessmentStatus $status = AssessmentStatus::Published): Assessment
    {
        $assessment = Assessment::create([
            'program_id' => $program->id,
            'version' => (int) Assessment::where('program_id', $program->id)->max('version') + 1,
            'title' => 'Skills test',
            'time_limit_minutes' => $timeLimit,
            'status' => $status,
            'published_at' => $status === AssessmentStatus::Published ? now() : null,
        ]);

        $position = 1;
        foreach ($questionsPerSkill as $code => $count) {
            for ($n = 1; $n <= $count; $n++) {
                $item = $assessment->items()->create([
                    'position' => $position++,
                    'prompt' => "{$code} question {$n}",
                    'skill_id' => $this->skill($code)->id,
                ]);
                foreach (['Right', 'Wrong A', 'Wrong B', 'Wrong C'] as $i => $label) {
                    $item->options()->create(['position' => $i + 1, 'label' => $label, 'is_correct' => $i === 0]);
                }
            }
        }

        return $assessment;
    }

    protected function correctOptionId(AssessmentItem $item): int
    {
        return $item->options()->where('is_correct', true)->value('id');
    }

    protected function wrongOptionId(AssessmentItem $item): int
    {
        return $item->options()->where('is_correct', false)->value('id');
    }
}
