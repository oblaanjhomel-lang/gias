<?php

namespace App\Notifications;

/**
 * To a student when their program publishes a test they haven't taken.
 */
class AssessmentAvailable extends GiasNotification
{
    public function __construct(string $kind, int $assessmentId)
    {
        $what = $kind === 'skills' ? 'skills assessment' : 'personality questionnaire';

        parent::__construct(
            category: 'deadline',
            message: "Your program’s {$what} is ready. Complete it to be considered for placement.",
            actionPath: '/student/assessments',
            actionLabel: 'Open assessments',
            meta: ['kind' => $kind, 'assessment_id' => $assessmentId],
            subject: "GIAS: your {$what} is ready",
        );
    }
}
