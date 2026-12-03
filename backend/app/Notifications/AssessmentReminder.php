<?php

namespace App\Notifications;

/**
 * Weekly, to a student who hasn't submitted their program's published skills assessment.
 */
class AssessmentReminder extends GiasNotification
{
    public function __construct()
    {
        parent::__construct(
            category: 'deadline',
            message: 'You haven’t submitted your skills assessment yet. You need it to be considered for placement.',
            actionPath: '/student/assessments',
            actionLabel: 'Open assessment',
            meta: [],
            subject: 'GIAS reminder: your skills assessment',
        );
    }
}
