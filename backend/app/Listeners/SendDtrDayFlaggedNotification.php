<?php

namespace App\Listeners;

use App\Events\DtrDayFlagged;
use App\Notifications\DtrDayFlaggedNotice;

/**
 * The student: their supervisor flagged a day of their DTR.
 */
class SendDtrDayFlaggedNotification
{
    use SendsNotifications;

    public function handle(DtrDayFlagged $event): void
    {
        $entry = $event->entry->loadMissing(['weeklyReport', 'deployment.student.user', 'deployment.industryPartner']);

        $this->send([$entry->deployment->student->user], new DtrDayFlaggedNotice($entry));
    }
}
