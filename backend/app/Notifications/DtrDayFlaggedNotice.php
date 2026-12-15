<?php

namespace App\Notifications;

use App\Models\DtrEntry;

/**
 * To the student when the partner flags a day of their DTR, with the partner's note. Links to the
 * DTR tab at that day's week.
 */
class DtrDayFlaggedNotice extends GiasNotification
{
    public function __construct(DtrEntry $entry)
    {
        $week = $entry->weeklyReport->week_number;

        parent::__construct(
            category: 'deployment',
            message: "{$entry->deployment->industryPartner->company_name} flagged your DTR for {$entry->log_date->format('D j M')}: “{$entry->flag_note}” Fix the day and save it; you can’t submit week {$week} until you do.",
            actionPath: "/student/deployment?tab=dtr&week={$week}",
            actionLabel: 'Fix my DTR',
            meta: ['date' => $entry->log_date->toDateString(), 'week_number' => $week],
            subject: 'GIAS: a day in your DTR was flagged',
        );
    }
}
