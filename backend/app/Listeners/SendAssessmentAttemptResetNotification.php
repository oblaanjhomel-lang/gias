<?php

namespace App\Listeners;

use App\Events\AssessmentAttemptReset;
use App\Notifications\AssessmentAttemptResetNotice;

/**
 * The student, with the reason.
 */
class SendAssessmentAttemptResetNotification
{
    use SendsNotifications;

    public function handle(AssessmentAttemptReset $event): void
    {
        $attempt = $event->attempt->loadMissing('student.user');

        $this->send(
            [$attempt->student->user],
            new AssessmentAttemptResetNotice($attempt->kind->value, (string) $attempt->void_reason, $attempt->id),
        );
    }
}
