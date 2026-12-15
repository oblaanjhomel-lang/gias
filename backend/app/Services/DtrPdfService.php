<?php

namespace App\Services;

use App\Enums\WeeklyReportStatus;
use App\Models\Deployment;
use App\Models\DtrEntry;
use App\Models\User;
use App\Models\WeeklyReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revision R5: a monthly Daily Time Record in the style of Civil Service Form No. 48 (dompdf,
 * same setup as the Module 9 reports). Rows for days 1–31 with AM / PM arrival and departure and
 * the hours and minutes worked, the month's total, the student's certification and the
 * "Verified as to the prescribed office hours" line for the partner's on-site supervisor.
 * Weeks countersigned in the month print their signer and date.
 */
class DtrPdfService
{
    public function __construct(private readonly DtrService $dtr) {}

    /** The student's own (active or latest) deployment. */
    public function forStudent(User $studentUser, ?string $month): Response
    {
        return $this->download($this->dtr->readableDeploymentOf($studentUser), $month);
    }

    /** An intern at the partner's site, while active or completed (closed → 404). */
    public function forPartner(User $partnerUser, Deployment $deployment, ?string $month): Response
    {
        $this->dtr->ensurePartnerCanView($partnerUser, $deployment);

        return $this->download($deployment, $month);
    }

    /** Coordinator / admin (the route checks DeploymentPolicy::view). */
    public function forMonitoring(Deployment $deployment, ?string $month): Response
    {
        return $this->download($deployment, $month);
    }

    public function download(Deployment $deployment, ?string $month): Response
    {
        [$year, $monthNumber] = DtrService::parseMonth($month);
        $deployment->loadMissing(['student.user.program', 'industryPartner']);
        $filename = sprintf('dtr-%s-%04d-%02d.pdf', $deployment->student->student_number, $year, $monthNumber);

        return $this->pdf($deployment, $year, $monthNumber)->download($filename);
    }

    public function pdf(Deployment $deployment, int $year, int $month): DomPdf
    {
        $deployment->loadMissing(['student.user.program', 'industryPartner']);
        $result = $this->dtr->monthlyDtr($deployment, $year, $month);
        $first = CarbonImmutable::create($year, $month, 1);
        $byDay = $result['entries']->keyBy(fn (DtrEntry $e) => (int) $e->log_date->day);

        $rows = [];
        for ($day = 1; $day <= 31; $day++) {
            $date = $day <= $first->daysInMonth ? $first->setDay($day) : null;
            /** @var DtrEntry|null $entry */
            $entry = $byDay->get($day);
            $rows[] = [
                'day' => $day,
                'weekday' => $date?->format('D'),
                'weekend' => $date?->isWeekend() ?? false,
                'exists' => $date !== null,
                'am_in' => $entry ? self::clock($entry->time('am_in')) : '',
                'am_out' => $entry ? self::clock($entry->time('am_out')) : '',
                'pm_in' => $entry ? self::clock($entry->time('pm_in')) : '',
                'pm_out' => $entry ? self::clock($entry->time('pm_out')) : '',
                'hours' => $entry ? intdiv($entry->minutes, 60) : null,
                'minutes' => $entry ? $entry->minutes % 60 : null,
                'remarks' => $entry?->remarks,
                'late' => $entry?->late_entry ?? false,
                'verification' => $entry?->verification(),
            ];
        }

        $totalMinutes = (int) $result['entries']->sum('minutes');
        $weeks = WeeklyReport::query()
            ->where('deployment_id', $deployment->id)
            ->where('period_start', '<=', $first->endOfMonth()->toDateString())
            ->where('period_end', '>=', $first->toDateString())
            ->with('signedBy')
            ->orderBy('week_number')
            ->get()
            ->map(fn (WeeklyReport $r) => [
                'week' => $r->week_number,
                'period' => $r->period_start->format('j M').' – '.$r->period_end->format('j M Y'),
                'status' => $r->status->value,
                'signed' => $r->status === WeeklyReportStatus::Signed
                    ? ($r->signedBy?->name ?? 'Industry Partner').' on '.$r->signed_at?->timezone(config('gias.local_timezone'))->format('j M Y')
                    : null,
                'hours' => (float) $r->total_hours,
            ]);

        $student = $deployment->student;
        $partner = $deployment->industryPartner;

        $pdf = Pdf::loadView('reports.dtr', [
            'title' => 'Daily Time Record',
            'name' => $student->user->name,
            'studentNumber' => $student->student_number,
            'program' => $student->user->program?->code,
            'company' => $partner->company_name,
            'supervisor' => $partner->contact_person,
            'monthLabel' => $first->format('F Y'),
            'rows' => $rows,
            'totalHours' => intdiv($totalMinutes, 60),
            'totalMinutes' => $totalMinutes % 60,
            'daysLogged' => $result['meta']['days_logged'],
            'lateEntries' => $result['meta']['late_entries'],
            'verifiedDays' => collect($rows)->where('verification', DtrEntry::VERIFIED)->count(),
            'flaggedDays' => collect($rows)->where('verification', DtrEntry::FLAGGED)->count(),
            'weeks' => $weeks,
            'generated' => CarbonImmutable::now(config('gias.local_timezone'))->format('j M Y, g:i A'),
        ])
            ->setOption(['default_font' => 'DejaVu Sans', 'enable_font_subsetting' => true])
            ->setPaper('a4', 'portrait');

        return $pdf;
    }

    /** "08:00" → "8:00", "13:05" → "1:05" (12-hour, as written on Form 48). */
    private static function clock(?string $time): string
    {
        if ($time === null) {
            return '';
        }
        [$h, $m] = explode(':', $time);
        $hour = (int) $h % 12 ?: 12;

        return "{$hour}:{$m}";
    }
}
