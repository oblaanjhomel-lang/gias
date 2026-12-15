<?php

namespace Tests\Concerns;

use App\Models\DtrEntry;
use App\Models\WeeklyReport;

/**
 * Revision R5: a weekly report's hours are its week's DTR entries, and submitting / signing
 * recomputes total_hours from them. Fixture reports therefore get matching entries.
 */
trait CreatesDtrEntries
{
    /**
     * Log $hours across the report's days, up to 12 h a day (06:00–12:00, 12:00–18:00).
     * A week holds at most 84 h: larger fixture totals (a whole term in one signed week) keep
     * their stored total only, which is fine as long as that week isn't submitted or signed again.
     */
    protected function withDtr(WeeklyReport $report, float $hours): WeeklyReport
    {
        $remaining = (int) round($hours * 60);
        if ($remaining > 7 * 720) {
            return $report;
        }

        for ($day = 0; $remaining > 0; $day++) {
            $minutes = min(720, $remaining);
            $remaining -= $minutes;
            $am = min(360, $minutes);
            $pm = $minutes - $am;

            DtrEntry::create([
                'deployment_id' => $report->deployment_id,
                'weekly_report_id' => $report->id,
                'log_date' => $report->period_start->copy()->addDays($day)->toDateString(),
                'am_in' => '06:00',
                'am_out' => self::clockTime(360 + $am),
                'pm_in' => $pm > 0 ? '12:00' : null,
                'pm_out' => $pm > 0 ? self::clockTime(720 + $pm) : null,
                'minutes' => $minutes,
            ]);
        }

        return $report;
    }

    private static function clockTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
