<?php

namespace App\Notifications;

/**
 * Weekly, to a student who hasn't submitted a published test of their program.
 */
class AssessmentReminder extends GiasNotification
{
    public function __construct(string $kind)
    {
        $what = $kind === 'skills' ? 'skills assessment' : 'personality questionnaire';

        parent::__construct(
            category: 'deadline',
            message: "You haven’t submitted your {$what} yet. You need both assessments to be considered for placement.",
            actionPath: '/student/assessments',
            actionLabel: 'Open assessments',
            meta: ['kind' => $kind],
            subject: "GIAS reminder: your {$what}",
        );
    }
}
