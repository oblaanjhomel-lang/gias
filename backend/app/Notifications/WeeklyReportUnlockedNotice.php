<?php

namespace App\Notifications;

use App\Models\WeeklyReport;

/**
 * A signed weekly report was unlocked for correction (Revision R3).
 */
class WeeklyReportUnlockedNotice extends GiasNotification
{
    public static function forStudent(WeeklyReport $report): self
    {
        return new self(
            "Your week {$report->week_number} report was unlocked for correction: {$report->return_note}.",
            '/student/deployment',
            'Fix my report',
            ['report_id' => $report->id],
        );
    }

    public static function forPartner(WeeklyReport $report): self
    {
        return new self(
            "Week {$report->week_number} of {$report->deployment->student->user->name}’s report will need your signature again.",
            '/partner/interns',
            'View our interns',
            ['report_id' => $report->id, 'deployment_id' => $report->deployment_id],
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(string $message, string $actionPath, string $actionLabel, array $meta = [])
    {
        parent::__construct('deployment', $message, $actionPath, $actionLabel, $meta, 'GIAS: a weekly report was unlocked');
    }
}
