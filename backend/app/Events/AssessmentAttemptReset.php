<?php

namespace App\Events;

use App\Models\AssessmentAttempt;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A coordinator / admin voided a student's attempt (with a reason) so they can start again
 * (AttemptReviewService).
 */
class AssessmentAttemptReset implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly AssessmentAttempt $attempt) {}
}
