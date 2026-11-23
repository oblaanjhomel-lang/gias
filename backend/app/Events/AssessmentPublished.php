<?php

namespace App\Events;

use App\Models\Assessment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A coordinator / admin published a version of a program's skills test or personality
 * questionnaire (AssessmentBuilderService).
 */
class AssessmentPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Assessment $assessment) {}
}
