<?php

namespace App\Enums;

/**
 * How a program places its students.
 *  - Skills: the skills test and the three recommenders (cos, WSM, fuzzy).
 *  - RandomDraw: no skills test; GIAS draws the unplaced students in random order and gives each
 *    the nearest partner (to their home) that accepts the program and has an open slot.
 *  - StudentPreference: no skills test; each student ranks up to 3 partners, and GIAS gives each
 *    student their highest choice that still has an open slot (earliest choices first).
 */
enum PlacementMethod: string
{
    case Skills = 'skills';
    case RandomDraw = 'random_draw';
    case StudentPreference = 'student_preference';

    public function usesSkillsTest(): bool
    {
        return $this === self::Skills;
    }

    /** The draft "algorithm" (and a placement's algorithm_used) of a method without skills ranks. */
    public function draftAlgorithm(): ?string
    {
        return match ($this) {
            self::Skills => null,
            self::RandomDraw => 'random',
            self::StudentPreference => 'preference',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Skills => 'skills-based matching',
            self::RandomDraw => 'random draw',
            self::StudentPreference => 'student preference',
        };
    }
}
