<?php

namespace App\Events;

use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A coordinator / admin unlocked a SIGNED report on a reopened deployment (signed → returned).
 */
class WeeklyReportUnlocked implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly WeeklyReport $report,
        public readonly User $actor,
    ) {}
}
