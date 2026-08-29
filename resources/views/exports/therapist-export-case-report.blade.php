{{-- Therapist bulk export — one case report PDF including all of that case's sessions.
     Rendered by dompdf inside a queued job — no request/session/auth context available,
     so $generatedBy must always be passed in explicitly by the caller. --}}
@php
    use Carbon\Carbon;

    $user = $patient->user;

    $fullName = trim(implode(' ', array_filter([
        $user?->first_name,
        $user?->middle_name,
        $user?->last_name,
    ])));

    $age = $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->age : null;

    $genderDisplay = match ($user?->gender) {
        'male' => 'Male',
        'female' => 'Female',
        default => '—',
    };

    $badgeClass = match ($case->status) {
        'active' => 'badge-green',
        'on_hold' => 'badge-amber',
        default => 'badge-gray',
    };
    $statusLabel = ucfirst(str_replace('_', ' ', (string) $case->status));

    $physical = \App\Domains\Templates\Support\PhysicalExamSystemTemplates::summarize($case->formEntries);
    $lifestyle = $case->lifestyles;
    $psychological = $case->psychologicalRecords;
    $sessions = $case->workoutSessions;
    $painPoints = $case->painPoints;
    $showDischargeSummary = $case->status === 'closed' && filled($case->discharge_summary);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Case report · {{ $case->title }}</title>
<style>
    {!! \App\Core\Export\ArabicTextShaper::fontFaceCss() !!}

    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #111; }

    /* Applied only to fields where Arabic text was actually detected — see
       the arabicText Blade directive — so English/mixed content elsewhere
       is unaffected. */
    .arabic-text {
        font-family: 'Amiri', 'DejaVu Sans', sans-serif;
        /* Pinned regardless of the surrounding element's weight (e.g. the
           500/600 used by field/table styles below) — only "normal" and
           "bold" Amiri faces are registered, and dompdf silently falls back
           to a font with no Arabic glyphs for any other computed weight. */
        font-weight: normal;
        direction: rtl;
        unicode-bidi: embed;
        text-align: right;
        white-space: pre-line;
        word-break: break-word;
    }

    .page { padding: 32px 36px; }

    .header { width: 100%; border-bottom: 1.5px solid #1a56db; padding-bottom: 12px; margin-bottom: 16px; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: 180px; height: auto; }
    .clinic-info { text-align: right; font-size: 11px; color: #6b7280; line-height: 1.6; }
    .clinic-info .clinic-name { font-weight: bold; color: #111; font-size: 13px; }

    .patient-name { font-size: 22px; font-weight: bold; color: #111; margin-bottom: 4px; }
    .patient-meta { font-size: 12px; color: #6b7280; margin-bottom: 14px; }

    .section { margin-bottom: 16px; }
    .section-title, .sub-title {
        font-size: 11px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 4px; margin-bottom: 8px; margin-top: 12px;
    }

    .grid-2 { display: table; width: 100%; }
    .grid-2 .cell { display: table-cell; width: 50%; padding: 3px 6px 6px 0; vertical-align: top; }
    .field-label { font-size: 11px; color: #9ca3af; margin-bottom: 2px; }
    .field-value { font-size: 13px; color: #111; font-weight: 500; }
    .field-block { margin-top: 6px; }

    table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: 5px 6px;
         border-bottom: 0.5px solid #e5e7eb; font-size: 11px; }
    td { padding: 6px; border-bottom: 0.5px solid #f3f4f6; color: #111; vertical-align: top; }

    .badge { font-size: 10px; padding: 2px 8px; border-radius: 99px; }
    .badge-green { background: #dcfce7; color: #166534; }
    .badge-gray { background: #f3f4f6; color: #6b7280; }
    .badge-amber { background: #fef3c7; color: #92400e; }

    .case-head {
        margin-bottom: 14px;
        border: 0.5px solid #e5e7eb;
        border-radius: 4px;
        padding: 12px;
    }
    .case-head__row { width: 100%; }
    .case-head__row td { padding: 0; border: none; }
    .case-head__title { font-size: 15px; font-weight: bold; }
    .case-head__meta { font-size: 12px; color: #6b7280; margin-top: 5px; }

    .footer {
        border-top: 0.5px solid #e5e7eb;
        padding-top: 8px;
        margin-top: 16px;
        width: 100%;
    }
    .footer td { padding: 0; border: none; font-size: 11px; color: #9ca3af; }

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
                    <div class="clinic-name">TheraLink Team</div>
                    <div>Physiotherapy Department</div>
                    <div>Case Report — Confidential</div>
                    <div>Generated: {{ now()->format('M d, Y') }}</div>
                    <div>By: @arabicText($generatedBy)</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Patient identity --}}
    <div class="patient-name">{{ $fullName !== '' ? '' : '—' }}@arabicText($fullName)</div>
    <div class="patient-meta">
        File No: {{ $patient->file_no ?? '—' }}
        @if ($age !== null) &middot; Age {{ $age }} @endif
        &middot; {{ $genderDisplay }}
        @if ($user?->phone) &middot; @phoneDisplay($user->phone) @endif
    </div>

    {{-- Case head --}}
    <div class="section">
        <div class="case-head">
            <table class="case-head__row">
                <tr>
                    <td><span class="case-head__title">@if ($case->title)@arabicText($case->title)@else Case @endif</span></td>
                    <td style="text-align: right">
                        <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                    </td>
                </tr>
            </table>
            <div class="case-head__meta">
                @if ($case->body_area)@arabicText($case->body_area) @endif
                @if ($case->severity)&middot; {{ ucfirst((string) $case->severity) }} @endif
                &middot; Started:
                {{ $case->injury_date ? Carbon::parse($case->injury_date)->format('M d, Y') : '—' }}
                @if ($case->end_date)
                    &middot; Closed: {{ Carbon::parse($case->end_date)->format('M d, Y') }}
                @endif
            </div>
            <div class="grid-2" style="margin-top: 8px">
                <div class="cell">
                    <div class="field-label">Injury type</div>
                    <div class="field-value">@if ($case->injury_type)@arabicText($case->injury_type)@else — @endif</div>
                </div>
                <div class="cell">
                    <div class="field-label">Cause</div>
                    <div class="field-value">@if ($case->cause)@arabicText($case->cause)@else — @endif</div>
                </div>
            </div>
            @if ($case->diagnose)
                <div class="field-block">
                    <div class="field-label">Diagnosis</div>
                    <div class="field-value">@arabicText($case->diagnose)</div>
                </div>
            @endif
            @if ($patient->reffered_by || $patient->referred_date || $patient->note || $patient->pmh || $patient->general_health_status || $patient->referral_medication)
                <div class="field-block">
                    <div class="field-label">Referral &amp; background (patient-level)</div>
                    @if ($patient->reffered_by)
                        <div class="field-value">Referred by Dr.: @arabicText($patient->reffered_by)</div>
                    @endif
                    @if ($patient->referred_date)
                        <div class="field-value">Date of referral: {{ Carbon::parse($patient->referred_date)->format('M d, Y') }}</div>
                    @endif
                    @if ($patient->note)
                        <div class="field-value">@arabicText($patient->note)</div>
                    @endif
                    @if ($patient->pmh)
                        <div class="field-value">@arabicText($patient->pmh)</div>
                    @endif
                    @if ($patient->general_health_status)
                        <div class="field-value">@arabicText($patient->general_health_status)</div>
                    @endif
                    @if ($patient->referral_medication)
                        <div class="field-value">Medication: @arabicText($patient->referral_medication)</div>
                    @endif
                </div>
            @endif
            @if ($case->activities_personal || $case->activities_work || $case->activities_devices)
                <div class="field-block">
                    <div class="field-label">Activities</div>
                    @if ($case->activities_personal)
                        <div class="field-value">Personal Activities: @arabicText($case->activities_personal)</div>
                    @endif
                    @if ($case->activities_work)
                        <div class="field-value">Occupational / Work Activities: @arabicText($case->activities_work)</div>
                    @endif
                    @if ($case->activities_devices)
                        <div class="field-value">Assistive / Adaptive Devices: @arabicText($case->activities_devices)</div>
                    @endif
                </div>
            @endif
            @if ($case->notes)
                <div class="field-block">
                    <div class="field-label">Case notes</div>
                    <div class="field-value">@arabicText($case->notes)</div>
                </div>
            @endif
            @if ($showDischargeSummary)
                <div class="field-block">
                    <div class="field-label">Discharge summary</div>
                    <div class="field-value">@arabicText($case->discharge_summary)</div>
                </div>
            @endif
        </div>

        {{-- Sessions summary --}}
        <div class="sub-title">Sessions</div>
        @if ($sessions->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Duration</th>
                        <th>Pain before</th>
                        <th>Pain after</th>
                        <th>Progression</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sessions->sortBy('session_date')->values() as $i => $session)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $session->session_date ? Carbon::parse($session->session_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $session->duration_minutes ? $session->duration_minutes.' min' : '—' }}</td>
                            <td>{{ $session->pain_level_before !== null ? $session->pain_level_before : '—' }}</td>
                            <td>{{ $session->pain_level_after !== null ? $session->pain_level_after : '—' }}</td>
                            <td>@if ($session->progression_evaluation)@arabicText($session->progression_evaluation)@else — @endif</td>
                            <td>@if ($session->notes)@arabicText(\Illuminate\Support\Str::limit($session->notes, 120))@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- Per-session exercise detail --}}
            @foreach ($sessions->sortBy('session_date')->values() as $i => $session)
                @if ($session->sessionExercises->count() > 0)
                    <div class="sub-title">Session {{ $i + 1 }} exercises ({{ $session->session_date ? Carbon::parse($session->session_date)->format('M d, Y') : '—' }})</div>
                    <table>
                        <thead>
                            <tr>
                                <th>Exercise</th>
                                <th>Sets</th>
                                <th>Reps</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($session->sessionExercises as $se)
                                <tr>
                                    <td>@if ($se->exercise?->name)@arabicText($se->exercise->name)@else — @endif</td>
                                    <td>{{ $se->sets ?? '—' }}</td>
                                    <td>{{ $se->reps ?? '—' }}</td>
                                    <td>@if ($se->notes)@arabicText($se->notes)@else — @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endforeach
        @else
            <div class="empty">No sessions recorded for this case.</div>
        @endif

        {{-- Pain map --}}
        <div class="sub-title">Pain map</div>
        @if ($painPoints->count() > 0)
            {{-- The visual body-map marker overlay isn't reproduced in the PDF —
                 dompdf export has no image-compositing step for the markers, so
                 this lists the underlying point data instead of guessing at a
                 rendered graphic. --}}
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Position (from left)</th>
                        <th>Position (from top)</th>
                        <th>Severity</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($painPoints as $i => $point)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ number_format((float) $point->x * 100, 1) }}%</td>
                            <td>{{ number_format((float) $point->y * 100, 1) }}%</td>
                            <td>{{ ucfirst((string) $point->severity) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No pain map recorded for this case.</div>
        @endif
    </div>

    {{-- Physical assessment --}}
    @if ($physical['has_any_data'])
        <div class="section">
            <div class="section-title">Physical assessment</div>
            <table>
                <thead>
                    <tr>
                        <th>Pain (0–10)</th>
                        <th>Inspection</th>
                        <th>Palpation</th>
                        <th>Medications</th>
                        <th>Functional limits</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $physical['pain_level'] ?? '—' }}</td>
                        <td>@if ($physical['inspection'] ?? null)@arabicText($physical['inspection'])@else — @endif</td>
                        <td>@if ($physical['palpation'] ?? null)@arabicText($physical['palpation'])@else — @endif</td>
                        <td>@if ($physical['medications_for_problem'] ?? null)@arabicText($physical['medications_for_problem'])@else — @endif</td>
                        <td>@if ($physical['functional_limitations'] ?? null)@arabicText($physical['functional_limitations'])@else — @endif</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    {{-- Lifestyle --}}
    @if ($lifestyle->count() > 0)
        <div class="section">
            <div class="section-title">Lifestyle</div>
            <table>
                <thead>
                    <tr>
                        <th>Activity</th>
                        <th>Work</th>
                        <th>Sleep</th>
                        <th>Diet</th>
                        <th>Smoking</th>
                        <th>Alcohol</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lifestyle as $row)
                        <tr>
                            <td>{{ $row->physical_activities_level ?: '—' }}</td>
                            <td>@if ($row->work_type)@arabicText($row->work_type)@else — @endif</td>
                            <td>{{ $row->sleep_quality ?: '—' }}</td>
                            <td>{{ $row->diet_quality ?: '—' }}</td>
                            <td>{{ $row->smoking ?: '—' }}</td>
                            <td>{{ $row->alcohol ?: '—' }}</td>
                            <td>@if ($row->notes)@arabicText($row->notes)@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Psychological --}}
    @if ($psychological->count() > 0)
        <div class="section">
            <div class="section-title">Psychological</div>
            <table>
                <thead>
                    <tr>
                        <th>Stress</th>
                        <th>Motivation</th>
                        <th>Mental barriers</th>
                        <th>Compliance</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($psychological as $row)
                        <tr>
                            <td>{{ $row->stress_level !== null ? $row->stress_level : '—' }}</td>
                            <td>{{ $row->motivation_level !== null ? $row->motivation_level : '—' }}</td>
                            <td>@if ($row->mental_barriers)@arabicText($row->mental_barriers)@else — @endif</td>
                            <td>{{ $row->compliance_level ?: '—' }}</td>
                            <td>@if ($row->notes)@arabicText($row->notes)@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Footer --}}
    <table class="footer">
        <tr>
            <td>TheraLink &middot; Confidential &middot; Not for redistribution</td>
            <td style="text-align: right">Generated {{ now()->format('M d, Y \a\t H:i') }}</td>
        </tr>
    </table>

</div>
</body>
</html>
