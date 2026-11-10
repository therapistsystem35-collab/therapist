{{-- Patient-portal case report PDF. Rendered by dompdf — pure HTML + inline CSS only.
     On-demand render; not stored to disk. --}}
@php
    use Carbon\Carbon;

    $fullName = trim(implode(' ', array_filter([
        $patientUser?->first_name,
        $patientUser?->middle_name,
        $patientUser?->last_name,
    ])));

    $therapistName = ($therapist?->fullName() ?? '') ?: '—';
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
    @include('exports.partials.base-styles', [
        'accent' => '#0ea5e9',
        'bodyFontSize' => '13px',
        'bodyColor' => '#111',
        'logoWidth' => '180px',
    ])

    .doc-label { font-size: 12px; font-weight: bold; color: #0ea5e9; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 4px; }

    .case-title { font-size: 20px; font-weight: bold; color: #111; margin-bottom: 6px; }
    .case-meta { font-size: 12px; color: #6b7280; margin-bottom: 14px; }

    .info-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .info-table td {
        width: 25%; padding: 8px 12px 8px 0;
        vertical-align: top; border: none;
        border-bottom: 0.5px solid #f3f4f6;
    }
    .info-table tr:last-child td { border-bottom: none; }
    .info-table .lbl { font-size: 11px; color: #9ca3af; margin-bottom: 3px; }
    .info-table .val { font-size: 13px; color: #111; font-weight: 500; }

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
</style>
</head>
<body>
<div class="page">

    {{-- Header --}}
    @component('exports.partials.document-header', ['rightClass' => 'clinic-info'])
        <div class="clinic-name">{{ $therapistName }}</div>
        @if ($clinicAddress)
            <div>{{ $clinicAddress }}</div>
        @endif
        <div class="doc-label">Case Report</div>
        <div>Report available: {{ $generatedAt }}</div>
    @endcomponent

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
                    <div class="val">{{ $case->referred_by_dr ?: '—' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Referral &amp; background</div>
        @if ($case->date_of_referral)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Date of referral:</strong> {{ Carbon::parse($case->date_of_referral)->format('M d, Y') }}
            </div>
        @endif
        @if ($case->chief_complaint)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Chief Complaint</strong><br>
                {{ $case->chief_complaint }}
            </div>
        @endif
        @if ($case->past_medical_history)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Past Medical History</strong><br>
                {{ $case->past_medical_history }}
            </div>
        @endif
        @if ($case->general_health_status)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>General Health Status</strong><br>
                {{ $case->general_health_status }}
            </div>
        @endif
        @if ($case->referral_medication)
            <div class="summary-box" style="margin-bottom: 10px;">
                <strong>Medication</strong><br>
                {{ $case->referral_medication }}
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
        @if (! $case->date_of_referral && ! $case->chief_complaint && ! $case->past_medical_history && ! $case->general_health_status && ! $case->referral_medication && ! $case->activities_personal && ! $case->activities_work && ! $case->activities_devices)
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
                            <td>{{ $exerciseNames !== '' ? $exerciseNames : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No sessions recorded for this case.</div>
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
