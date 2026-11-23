<?php

namespace App\Enums;

/**
 * active → completed → closed (automatic, DeploymentClosureService). withdrawn = cancelled placement.
 */
enum DeploymentStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Closed = 'closed';
    case Withdrawn = 'withdrawn';

    /** Finished OJT: counted as completion in analytics. */
    public function isFinished(): bool
    {
        return $this === self::Completed || $this === self::Closed;
    }

    /** The hosting partner may see the intern's records. */
    public function isVisibleToPartner(): bool
    {
        return $this === self::Active || $this === self::Completed;
    }

    /** @return list<string> */
    public static function finishedValues(): array
    {
        return [self::Completed->value, self::Closed->value];
    }

    /** @return list<string> */
    public static function partnerVisibleValues(): array
    {
        return [self::Active->value, self::Completed->value];
    }
}
