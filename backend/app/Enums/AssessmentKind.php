<?php

namespace App\Enums;

enum AssessmentKind: string
{
    case Skills = 'skills';
    case Personality = 'personality';

    public function label(): string
    {
        return match ($this) {
            self::Skills => 'skills assessment',
            self::Personality => 'personality questionnaire',
        };
    }
}
