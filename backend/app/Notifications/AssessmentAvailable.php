<?php

namespace App\Notifications;

/**
 * To a student when their program publishes the skills assessment and they have no attempt.
 */
class AssessmentAvailable extends GiasNotification
{
    public function __construct(int $assessmentId)
    {
        parent::__construct(
            category: 'deadline',
            message: 'Your program’s skills assessment is ready. Complete it to be considered for placement.',
            actionPath: '/student/assessments',
            actionLabel: 'Open assessment',
            meta: ['assessment_id' => $assessmentId],
            subject: 'GIAS: your skills assessment is ready',
        );
    }
}
