<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · {{ $name }} · {{ $monthLabel }}</title>
    <style>
        @page { margin: 14mm 22mm 14mm 22mm; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 8.5pt; color: #1d2125; }

        .form-no { font-size: 7pt; font-style: italic; color: #444; }
        .college { margin-top: 1mm; text-align: center; font-size: 8pt; color: #006B2B; font-weight: bold; }
        h1 { margin: 1.5mm 0 0; text-align: center; font-size: 13pt; letter-spacing: 1pt; }
        .ornament { text-align: center; font-size: 7pt; color: #777; margin-bottom: 3mm; }

        .name { margin-top: 2mm; text-align: center; font-size: 10.5pt; font-weight: bold; border-bottom: 0.6pt solid #1d2125; padding-bottom: 0.6mm; }
        .name-caption { text-align: center; font-size: 7pt; color: #555; }
        .info { width: 100%; margin-top: 2.5mm; font-size: 8pt; border-collapse: collapse; }
        .info td { padding: 0.6mm 0; vertical-align: top; }
        .info .label { color: #555; width: 34mm; }

        table.dtr { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 3mm; font-size: 8pt; }
        table.dtr th, table.dtr td { border: 0.6pt solid #1d2125; text-align: center; padding: 0.7mm 0.6mm; }
        table.dtr th { background: #E4EFE7; font-size: 7pt; color: #0B3D1A; }
        table.dtr td.day { text-align: left; padding-left: 1.4mm; white-space: nowrap; }
        table.dtr td.remarks { text-align: left; font-size: 6.5pt; color: #444; }
        table.dtr tr.weekend td { background: #f5f5f2; }
        table.dtr tr.none td { background: #eee; }
        table.dtr tr.total td { font-weight: bold; background: #E4EFE7; }
        .wd { color: #777; font-size: 6.5pt; }
        .late { color: #8a6514; font-weight: bold; }
        .ok { color: #006B2B; font-weight: bold; }
        .flag { color: #b42318; font-weight: bold; }

        .certify { margin-top: 4mm; font-size: 8pt; text-align: justify; line-height: 1.4; }
        .sign { margin-top: 9mm; text-align: center; }
        .sign .line { border-top: 0.6pt solid #1d2125; width: 70mm; margin: 0 auto; padding-top: 0.8mm; font-weight: bold; }
        .sign .caption { font-size: 7pt; color: #555; }
        .verified { margin-top: 6mm; font-size: 8pt; }

        h2 { font-size: 8.5pt; margin: 5mm 0 1.5mm; color: #006B2B; }
        table.weeks { width: 100%; border-collapse: collapse; font-size: 7.5pt; }
        table.weeks td { padding: 0.6mm 1mm; border-bottom: 0.4pt solid #ddd; }
        .note { font-size: 6.8pt; color: #555; margin-top: 2mm; }
        .footer { margin-top: 4mm; font-size: 6.5pt; color: #777; border-top: 0.5pt solid #C9A54E; padding-top: 1mm; }
    </style>
</head>
<body>
    <div class="form-no">Civil Service Form No. 48 (style)</div>
    <div class="college">Davao del Norte State College · GIAS</div>
    <h1>DAILY TIME RECORD</h1>
    <div class="ornament">-----o0o-----</div>

    <div class="name">{{ $name }}</div>
    <div class="name-caption">(Name)</div>

    <table class="info">
        <tr><td class="label">For the month of</td><td><strong>{{ $monthLabel }}</strong></td></tr>
        <tr><td class="label">Student number</td><td>{{ $studentNumber }}@if ($program) · {{ $program }}@endif</td></tr>
        <tr><td class="label">Host company</td><td>{{ $company }}</td></tr>
        <tr><td class="label">Official hours for arrival and departure</td><td>Regular days ____________ &nbsp; Saturdays ____________</td></tr>
    </table>

    <table class="dtr">
        <colgroup>
            <col style="width: 13%">
            <col style="width: 11%"><col style="width: 11%">
            <col style="width: 11%"><col style="width: 11%">
            <col style="width: 8%"><col style="width: 8%">
            <col style="width: 27%">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">Day</th>
                <th colspan="2">A.M.</th>
                <th colspan="2">P.M.</th>
                <th colspan="2">Rendered</th>
                <th rowspan="2">Remarks</th>
            </tr>
            <tr>
                <th>Arrival</th><th>Departure</th>
                <th>Arrival</th><th>Departure</th>
                <th>Hours</th><th>Min.</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr class="{{ ! $row['exists'] ? 'none' : ($row['weekend'] ? 'weekend' : '') }}">
                    <td class="day">{{ $row['day'] }}@if ($row['weekday']) <span class="wd">{{ $row['weekday'] }}</span>@endif @if ($row['late'])<span class="late">*</span>@endif @if ($row['verification'] === 'verified') <span class="ok">✓</span>@elseif ($row['verification'] === 'flagged') <span class="flag">!</span>@endif</td>
                    <td>{{ $row['am_in'] }}</td>
                    <td>{{ $row['am_out'] }}</td>
                    <td>{{ $row['pm_in'] }}</td>
                    <td>{{ $row['pm_out'] }}</td>
                    <td>{{ $row['hours'] ?? '' }}</td>
                    <td>{{ $row['minutes'] === null ? '' : sprintf('%02d', $row['minutes']) }}</td>
                    <td class="remarks">{{ $row['remarks'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td class="day">TOTAL</td>
                <td colspan="4" style="text-align: right; padding-right: 2mm;">{{ $daysLogged }} {{ $daysLogged === 1 ? 'day' : 'days' }} logged</td>
                <td>{{ $totalHours }}</td>
                <td>{{ sprintf('%02d', $totalMinutes) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
    @if ($lateEntries > 0)
        <div class="note"><span class="late">*</span> Late entry: logged more than {{ config('gias.dtr.late_entry_days') }} days after the day it records ({{ $lateEntries }} this month).</div>
    @endif
    @if ($verifiedDays > 0 || $flaggedDays > 0)
        <div class="note">@if ($verifiedDays > 0)<span class="ok">✓</span> Verified by the on-site supervisor, day by day or through the weekly countersignature ({{ $verifiedDays }} this month).@endif @if ($flaggedDays > 0)<span class="flag">!</span> Flagged by the supervisor for correction ({{ $flaggedDays }}).@endif</div>
    @endif

    <div class="certify">
        I certify on my honor that the above is a true and correct report of the hours of work performed,
        record of which was made daily at the time of arrival and departure from office.
    </div>
    <div class="sign">
        <div class="line">{{ $name }}</div>
        <div class="caption">Signature of the student trainee</div>
    </div>

    <div class="verified">VERIFIED as to the prescribed office hours:</div>
    <div class="sign" style="margin-top: 7mm;">
        <div class="line">{{ $supervisor }}</div>
        <div class="caption">On-site supervisor, {{ $company }}</div>
    </div>

    <h2>Weekly countersignatures in GIAS</h2>
    <table class="weeks">
        @forelse ($weeks as $week)
            <tr>
                <td style="width: 14%;">Week {{ $week['week'] }}</td>
                <td style="width: 30%;">{{ $week['period'] }}</td>
                <td>
                    @if ($week['signed'])
                        Countersigned by {{ $week['signed'] }}
                    @else
                        {{ ucfirst($week['status']) }}, not countersigned yet
                    @endif
                </td>
            </tr>
        @empty
            <tr><td>No weekly reports in this month.</td></tr>
        @endforelse
    </table>

    <div class="footer">Generated by GIAS on {{ $generated }}. Hours count toward the OJT requirement only once their week is countersigned.</div>
</body>
</html>
