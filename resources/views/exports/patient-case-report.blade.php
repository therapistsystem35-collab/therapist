{{-- Patient-portal case report PDF. Rendered by dompdf — pure HTML + inline CSS only.
     On-demand render; not stored to disk. --}}
@php
    use Carbon\Carbon;

    $fullName = trim(implode(' ', array_filter([
        $patientUser?->first_name,
        $patientUser?->middle_name,
        $patientUser?->last_name,
    ])));

    $therapistName = $therapist?->fullName() ?: '—';
    $clinicAddress = $therapistProfile?->clinic_address;
    $licenseNb = $therapistProfile?->license_nb;

    $statusLabel = ucfirst(str_replace('_', ' ', (string) $case->status));

    $generatedAt = $case->report_generated_at
        ? Carbon::parse($case->report_generated_at)->format('M d, Y')
        : '—';
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Case report · {{ $case->title }}</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #111; }

    .page { padding: 32px 36px; }

    .header { width: 100%; border-bottom: 1.5px solid #0ea5e9; padding-bottom: 12px; margin-bottom: 16px; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: 180px; height: auto; }
    .clinic-info { text-align: right; font-size: 11px; color: #6b7280; line-height: 1.6; }
    .clinic-info .clinic-name { font-weight: bold; color: #111; font-size: 13px; }
    .doc-label { font-size: 12px; font-weight: bold; color: #0ea5e9; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 4px; }

    .case-title { font-size: 20px; font-weight: bold; color: #111; margin-bottom: 6px; }
    .case-meta { font-size: 12px; color: #6b7280; margin-bottom: 14px; }

    .section { margin-bottom: 16px; }
    .section-title {
        font-size: 11px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 4px; margin-bottom: 8px;
    }

    .info-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .info-table td {
        width: 25%; padding: 8px 12px 8px 0;
        vertical-align: top; border: none;
        border-bottom: 0.5px solid #f3f4f6;
    }
    .info-table tr:last-child td { border-bottom: none; }
    .info-table .lbl { font-size: 11px; color: #9ca3af; margin-bottom: 3px; }
    .info-table .val { font-size: 13px; color: #111; font-weight: 500; }

    table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: 5px 6px;
         border-bottom: 0.5px solid #e5e7eb; font-size: 11px; }
    td { padding: 6px; border-bottom: 0.5px solid #f3f4f6; color: #111; vertical-align: top; }

    .summary-box {
        border: 0.5px solid #e5e7eb;
        border-radius: 4px;
        padding: 12px;
        font-size: 13px;
        line-height: 1.6;
        color: #374151;
    }

    .pain-trend {
        font-size: 14px;
        font-weight: 600;
        color: #111;
        margin-top: 4px;
    }
    .pain-trend .muted { font-weight: normal; color: #6b7280; font-size: 12px; }

    .footer {
        border-top: 0.5px solid #e5e7eb;
        padding-top: 8px;
        margin-top: 16px;
        width: 100%;
    }
    .footer td { padding: 0; border: none; font-size: 11px; color: #9ca3af; }

    .muted { color: #9ca3af; }
    .empty { font-size: 12px; color: #9ca3af; font-style: italic; }
</style>
</head>
<body>
<div class="page">

    {{-- Header --}}
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    @include('exports.partials.logo')
                </td>
                <td class="clinic-info">
                    <div class="clinic-name">{{ $therapistName }}</div>
                    @if ($clinicAddress)
                        <div>{{ $clinicAddress }}</div>
                    @endif
                    <div class="doc-label">Case Report</div>
                    <div>Report available: {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Case + patient identity --}}
    <div class="case-title">{{ $case->title ?: 'Untitled case' }}</div>
    <div class="case-meta">
        {{ $fullName !== '' ? $fullName : '—' }}
        @if ($patientUser?->date_of_birth)
            &middot; DOB {{ Carbon::parse($patientUser->date_of_birth)->format('M d, Y') }}
        @endif
        @if ($case->injury_date || $case->end_date)
            &middot; Case period:
            {{ $case->injury_date ? Carbon::parse($case->injury_date)->format('M d, Y') : '—' }}
            –
            {{ $case->end_date ? Carbon::parse($case->end_date)->format('M d, Y') : '—' }}
        @endif
    </div>

    {{-- Key facts --}}
    <div class="section">
        <div class="section-title">Key facts</div>
        <table class="info-table">
            <tr>
                <td>
                    <div class="lbl">Diagnosis</div>
                    <div class="val">{{ $case->diagnose ?: '—' }}</div>
                </td>
                <td>
                    <div class="lbl">Severity</div>
                    <div class="val">{{ $case->severity ?: '—' }}</div>
                </td>
                <td>
                    <div class="lbl">Status</div>
                    <div class="val">{{ $statusLabel }}</div>
                </td>
                <td>
                    <div class="lbl">Referred by</div>
                    <div class="val">{{ $patient->reffered_by ?: '—' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Referral &amp; background</div>
        @if ($patient->referred_date)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Date of referral:</strong> {{ Carbon::parse($patient->referred_date)->format('M d, Y') }}
            </div>
        @endif
        @if ($patient->note)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Chief Complaint</strong><br>
                {{ $patient->note }}
            </div>
        @endif
        @if ($patient->pmh)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Past Medical History</strong><br>
                {{ $patient->pmh }}
            </div>
        @endif
        @if ($patient->general_health_status)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>General Health Status</strong><br>
                {{ $patient->general_health_status }}
            </div>
        @endif
        @if ($patient->referral_medication)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Medication</strong><br>
                {{ $patient->referral_medication }}
            </div>
        @endif
        @if ($case->activities_personal || $case->activities_work || $case->activities_devices)
            <div class="summary-box">
                <strong>Activities</strong><br>
                @if ($case->activities_personal)Personal Activities: {{ $case->activities_personal }}<br>@endif
                @if ($case->activities_work)Occupational / Work Activities: {{ $case->activities_work }}<br>@endif
                @if ($case->activities_devices)Assistive / Adaptive Devices: {{ $case->activities_devices }}@endif
            </div>
        @endif
        @if (! $patient->referred_date && ! $patient->note && ! $patient->pmh && ! $patient->general_health_status && ! $patient->referral_medication && ! $case->activities_personal && ! $case->activities_work && ! $case->activities_devices)
            <div class="empty">No referral or activity background recorded for this case.</div>
        @endif
    </div>

    {{-- Clinical summary --}}
    <div class="section">
        <div class="section-title">Clinical summary</div>
        @if ($case->notes)
            <div class="summary-box">{{ $case->notes }}</div>
        @else
            <div class="empty">No case notes recorded.</div>
        @endif
    </div>

    {{-- Session history --}}
    <div class="section">
        <div class="section-title">Session history</div>
        @if ($sessions->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Duration</th>
                        <th>Pain before</th>
                        <th>Pain after</th>
                        <th>Exercises</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sessions as $i => $session)
                        @php
                            $exerciseNames = $session->sessionExercises
                                ->map(fn ($row) => $row->exercise?->name)
                                ->filter()
                                ->values()
                                ->implode(', ');
                        @endphp
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $session->session_date ? Carbon::parse($session->session_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $session->duration_minutes ? $session->duration_minutes.' min' : '—' }}</td>
                            <td>{{ $session->pain_level_before !== null ? $session->pain_level_before : '—' }}</td>
                            <td>{{ $session->pain_level_after !== null ? $session->pain_level_after : '—' }}</td>
                            <td>{{ $exerciseNames !== '' ? $exerciseNames : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No sessions recorded for this case.</div>
        @endif
    </div>

    {{-- Pain trend --}}
    <div class="section">
        <div class="section-title">Pain trend</div>
        @if ($painTrend['session_count'] > 0 && ($painTrend['avg_before'] !== null || $painTrend['avg_after'] !== null))
            <div class="pain-trend">
                Average pain before: {{ $painTrend['avg_before'] !== null ? $painTrend['avg_before'].'/10' : '—' }}
                &rarr;
                Average pain after: {{ $painTrend['avg_after'] !== null ? $painTrend['avg_after'].'/10' : '—' }}
            </div>
            <div class="muted" style="margin-top: 4px;">
                Based on {{ $painTrend['session_count'] }} session{{ $painTrend['session_count'] === 1 ? '' : 's' }} with recorded pain levels.
            </div>
        @else
            <div class="empty">No pain level data recorded across sessions.</div>
        @endif
    </div>

    {{-- Footer --}}
    <table class="footer">
        <tr>
            <td>
                This report reflects your case at the time it was closed. Downloaded copies are generated on demand.
            </td>
            <td style="text-align: right;">
                {{ $therapistName }}
                @if ($licenseNb)
                    <br>License: {{ $licenseNb }}
                @endif
                @if ($therapist?->email)
                    <br>{{ $therapist->email }}
                @endif
            </td>
        </tr>
    </table>

</div>
</body>
</html>
