<?php

namespace App\Http\Controllers;

use App\Http\Requests\UnlockWeeklyReportRequest;
use App\Http\Resources\WeeklyReportResource;
use App\Models\WeeklyReport;
use App\Services\WeeklyReportService;

/**
 * Coordinator (own program) / admin actions on a weekly report ({report}: WeeklyReportPolicy::unlock).
 */
class MonitoringReportController extends Controller
{
    public function __construct(private readonly WeeklyReportService $reportService) {}

    /** Revision R3: signed → returned for correction, on a reopened (completed) deployment. */
    public function unlock(UnlockWeeklyReportRequest $request, WeeklyReport $report): WeeklyReportResource
    {
        return new WeeklyReportResource(
            $this->reportService->unlockSigned($request->user(), $report, $request->validated('note')),
        );
    }
}
