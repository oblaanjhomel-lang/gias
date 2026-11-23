<?php

namespace App\Services;

use App\Models\Skill;
use App\Models\User;

/**
 * A student's own skill levels (read-only). From Module 5R they come only from the student's
 * submitted skills assessment (AttemptService writes them).
 */
class SkillService
{
    /**
     * @return list<array{skill_id: int, name: string, level: int}>
     */
    public function studentSkills(User $studentUser): array
    {
        return $studentUser->student()->firstOrFail()->skills()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Skill $s) => ['skill_id' => $s->id, 'name' => $s->name, 'level' => (int) $s->pivot->level])
            ->all();
    }
}
