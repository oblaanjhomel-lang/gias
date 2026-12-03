<?php

namespace App\Notifications;

/**
 * To a student whose skills assessment attempt was reset by their OJT Coordinator, with the reason.
 */
class AssessmentAttemptResetNotice extends GiasNotification
{
    public function __construct(string $reason, int $attemptId)
    {
        parent::__construct(
            category: 'deadline',
            message: "Your skills assessment attempt was reset: “{$reason}” You can take it again.",
            actionPath: '/student/assessments',
            actionLabel: 'Open assessment',
            meta: ['reason' => $reason, 'attempt_id' => $attemptId],
            subject: 'GIAS: your skills assessment was reset',
        );
    }
}
