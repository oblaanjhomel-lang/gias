<?php

namespace App\Listeners;

use App\Events\WeeklyReportUnlocked;
use App\Notifications\WeeklyReportUnlockedNotice;

/**
 * The student (fix and resubmit) and the hosting partner (will sign again); never the actor.
 */
class SendWeeklyReportUnlockedNotifications
{
    use SendsNotifications;

    public function handle(WeeklyReportUnlocked $event): void
    {
        $report = $event->report->loadMissing(['deployment.student.user', 'deployment.industryPartner.user']);

        $this->send([$report->deployment->student->user], WeeklyReportUnlockedNotice::forStudent($report));
        $this->send([$report->deployment->industryPartner->user], WeeklyReportUnlockedNotice::forPartner($report));
    }
}
