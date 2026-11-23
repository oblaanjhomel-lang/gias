<?php

namespace App\Notifications;

/**
 * To a student whose attempt was reset by their OJT Coordinator, with the reason.
 */
class AssessmentAttemptResetNotice extends GiasNotification
{
    public function __construct(string $kind, string $reason, int $attemptId)
    {
        $what = $kind === 'skills' ? 'skills assessment' : 'personality questionnaire';

        parent::__construct(
            category: 'deadline',
            message: "Your {$what} attempt was reset: “{$reason}” You can take it again.",
            actionPath: '/student/assessments',
            actionLabel: 'Open assessments',
            meta: ['kind' => $kind, 'reason' => $reason, 'attempt_id' => $attemptId],
            subject: "GIAS: your {$what} was reset",
        );
    }
}
