<?php

namespace App\Enums;

/**
 * Big Five traits, reported for every program. Informational only: never an input to
 * Cosine, WSM or Fuzzy.
 */
enum PersonalityTrait: string
{
    case Openness = 'openness';
    case Conscientiousness = 'conscientiousness';
    case Extraversion = 'extraversion';
    case Agreeableness = 'agreeableness';
    case EmotionalStability = 'emotional_stability';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::EmotionalStability => 'Emotional stability',
            default => ucfirst($this->value),
        };
    }
}
