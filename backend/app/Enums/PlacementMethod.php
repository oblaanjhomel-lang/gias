<?php

namespace App\Enums;

/**
 * How a program places its students.
 *  - Skills: the skills test and the three recommenders (cos, WSM, fuzzy).
 *  - RandomDraw: no skills test; GIAS draws the unplaced students in random order and gives each
 *    the nearest partner (to their home) that accepts the program and has an open slot.
 */
enum PlacementMethod: string
{
    case Skills = 'skills';
    case RandomDraw = 'random_draw';

    public function usesSkillsTest(): bool
    {
        return $this === self::Skills;
    }
}
