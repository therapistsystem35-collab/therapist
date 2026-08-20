{{-- Case-level report PDF export. Rendered by dompdf -- pure HTML + inline CSS only.
     Mirrors the therapist case detail page: case info, sessions, assigned templates. --}}
@php
    use Carbon\Carbon;
    use Illuminate\Support\Str;

    $user = $patient->user;
    $generatedBy = $therapist?->fullName() ?: ($therapist?->email ?? '—');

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

    $severityLabel = match ($case->severity) {
        'severe' => 'Severe',
        'moderate' => 'Moderate',
        'mild' => 'Mild',
        default => null,
    };

    $assignedTemplates = $case->formEntries
        ->filter(static fn ($entry): bool => $entry->isActive())
        ->sortBy(static fn ($entry): array => [
            $entry->filled_at === null ? 1 : 0,
            $entry->filled_at?->timestamp ?? $entry->assigned_at?->timestamp ?? 0,
        ])
        ->values();

    $sortedSessions = $sessions->sortBy('session_date')->values();
    $pdfText = static fn (?string $text): string => \App\Core\Export\ArabicTextShaper::renderMixedAware($text);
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

    .arabic-text {
        font-family: 'Amiri', 'DejaVu Sans', sans-serif;
        font-weight: normal;
        direction: rtl;
        unicode-bidi: embed;
        text-align: right;
        white-space: pre-line;
        word-break: break-word;
    }
    .arabic-text--mixed {
        direction: ltr;
        text-align: left;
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
    .section-title {
        font-size: 11px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 4px; margin-bottom: 8px; margin-top: 12px;
    }

    .grid-2 { display: table; width: 100%; }
    .grid-2 .cell { display: table-cell; width: 50%; padding: 3px 6px 6px 0; vertical-align: top; }
    .field-label { font-size: 11px; color: #9ca3af; margin-bottom: 2px; }
    .field-value { font-size: 13px; color: #111; font-weight: 500; }
    .field-block { margin-top: 8px; }
    .pre-line { white-space: pre-line; }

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

    .pain-down { color: #16a34a; font-weight: 600; }
    .pain-up { color: #dc2626; font-weight: 600; }
    .pain-flat { color: #9ca3af; font-weight: 600; }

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
                    <div>By: {!! $pdfText($generatedBy) !!}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="patient-name">{{ $fullName !== '' ? '' : '—' }}{!! $pdfText($fullName) !!}</div>
    <div class="patient-meta">
        File No: {{ $patient->file_no ?? '—' }}
        @if ($age !== null) &middot; Age {{ $age }} @endif
        &middot; {{ $genderDisplay }}
        @if ($user?->phone) &middot; @phoneDisplay($user->phone) @endif
    </div>

    <div class="section">
        <div class="case-head">
            <table class="case-head__row">
                <tr>
                    <td><span class="case-head__title">@if ($case->title){!! $pdfText($case->title) !!}@else Case @endif</span></td>
                    <td style="text-align: right">
                        <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                    </td>
                </tr>
            </table>
            <div class="case-head__meta">
                Timeline:
                {{ $case->injury_date ? Carbon::parse($case->injury_date)->format('M d, Y') : '—' }}
                @if ($case->end_date)
                    → {{ Carbon::parse($case->end_date)->format('M d, Y') }}
                @else
                    · Ongoing
                @endif
            </div>
        </div>

        <div class="section-title">Case info</div>
        <div class="grid-2">
            <div class="cell">
                <div class="field-label">Body area</div>
                <div class="field-value">@if ($case->body_area){!! $pdfText($case->body_area) !!}@else — @endif</div>
            </div>
            <div class="cell">
                <div class="field-label">Severity</div>
                <div class="field-value">{{ $severityLabel ?? '—' }}</div>
            </div>
        </div>
        <div class="grid-2">
            <div class="cell">
                <div class="field-label">Case type</div>
                <div class="field-value">@if ($case->injury_type){!! $pdfText($case->injury_type) !!}@else — @endif</div>
            </div>
            <div class="cell">
                <div class="field-label">Cause</div>
                <div class="field-value">@if ($case->cause){!! $pdfText($case->cause) !!}@else — @endif</div>
            </div>
        </div>
        <div class="field-block">
            <div class="field-label">Diagnosis</div>
            <div class="field-value pre-line">@if ($case->diagnose){!! $pdfText($case->diagnose) !!}@else — @endif</div>
        </div>
        <div class="field-block">
            <div class="field-label">Referred by Dr.</div>
            <div class="field-value pre-line">@if ($case->referred_by_dr){!! $pdfText($case->referred_by_dr) !!}@else — @endif</div>
        </div>
        <div class="field-block">
            <div class="field-label">Date of referral</div>
            <div class="field-value">@if ($case->date_of_referral){{ $case->date_of_referral->format('M d, Y') }}@else — @endif</div>
        </div>
        @if ($case->chief_complaint)
            <div class="field-block">
                <div class="field-label">Chief Complaint</div>
                <div class="field-value pre-line">{!! $pdfText($case->chief_complaint) !!}</div>
            </div>
        @endif
        @if ($case->past_medical_history)
            <div class="field-block">
                <div class="field-label">Past Medical History</div>
                <div class="field-value pre-line">{!! $pdfText($case->past_medical_history) !!}</div>
            </div>
        @endif
        @if ($case->general_health_status)
            <div class="field-block">
                <div class="field-label">General Health Status</div>
                <div class="field-value pre-line">{!! $pdfText($case->general_health_status) !!}</div>
            </div>
        @endif
        @if ($case->activities_personal || $case->activities_work || $case->activities_devices)
            <div class="field-block">
                <div class="field-label">Activities</div>
                <div class="field-value pre-line">@if ($case->activities_personal)Personal Activities: {!! $pdfText($case->activities_personal) !!}@endif
@if ($case->activities_work)
Occupational / Work Activities: {!! $pdfText($case->activities_work) !!}
@endif
@if ($case->activities_devices)
Assistive / Adaptive Devices: {!! $pdfText($case->activities_devices) !!}
@endif</div>
            </div>
        @endif
        <div class="field-block">
            <div class="field-label">Notes</div>
            <div class="field-value pre-line">@if ($case->notes){!! $pdfText($case->notes) !!}@else — @endif</div>
        </div>
        <div class="field-block">
            <div class="field-label">Discharge Summary</div>
            <div class="field-value pre-line">@if ($case->discharge_summary){!! $pdfText($case->discharge_summary) !!}@else — @endif</div>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Sessions</div>
        @if ($sortedSessions->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Duration</th>
                        <th>Pain</th>
                        <th>Progression</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sortedSessions as $i => $session)
                        @php
                            $pre = $session->pain_level_before;
                            $post = $session->pain_level_after;
                        @endphp
                        <tr>
                            <td>{{ $session->case_ordinal ?? $i + 1 }}</td>
                            <td>{{ $session->session_date ? Carbon::parse($session->session_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $session->duration_minutes ? $session->duration_minutes.' min' : '—' }}</td>
                            <td>
                                @if ($pre !== null || $post !== null)
                                    {{ $pre ?? '—' }} → {{ $post ?? '—' }}
                                    @if ($pre !== null && $post !== null)
                                        @if ($post < $pre)
                                            <span class="pain-down">↓</span>
                                        @elseif ($post > $pre)
                                            <span class="pain-up">↑</span>
                                        @else
                                            <span class="pain-flat">→</span>
                                        @endif
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td>@if ($session->progression_evaluation){!! $pdfText(Str::limit($session->progression_evaluation, 40)) !!}@else — @endif</td>
                            <td>@if ($session->notes){!! $pdfText(Str::limit($session->notes, 40)) !!}@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No sessions recorded yet.</div>
        @endif
    </div>

    <div class="section">
        <div class="section-title">Assigned templates</div>
        @if ($assignedTemplates->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Last filled</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($assignedTemplates as $entry)
                        @php
                            $templateName = trim((string) ($entry->template?->name ?? '')) ?: 'Deleted template';
                        @endphp
                        <tr>
                            <td>{!! $pdfText($templateName) !!}</td>
                            <td>{{ $entry->filled_at ? $entry->filled_at->format('M d, Y g:i A') : 'Not yet filled' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No templates assigned yet.</div>
        @endif
    </div>

    <table class="footer">
        <tr>
            <td>TheraLink &middot; Confidential &middot; Not for redistribution</td>
            <td style="text-align: right">
                Generated {{ now()->format('M d, Y \a\t H:i') }}
                @if ($therapist?->email)
                    <br>{{ $therapist->email }}
                @endif
            </td>
        </tr>
    </table>

</div>
</body>
</html>
