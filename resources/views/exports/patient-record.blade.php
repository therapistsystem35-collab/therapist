{{-- Patient record PDF export. Rendered by dompdf — pure HTML + inline CSS only.
     dompdf does not support external CSS, modern flexbox, or grid (use table layout).
     Logo is embedded via ExportLogoHelper base64 data URI (see exports.partials.logo). --}}
@php
    use Carbon\Carbon;

    $user = $patient->user;
    $auth = auth()->user();
    // Queued callers (no request/session context) pass $generatedBy explicitly;
    // request-scoped callers fall back to the authenticated user, as before.
    $generatedBy = (isset($generatedBy) && trim((string) $generatedBy) !== '')
        ? $generatedBy
        : (trim(($auth?->first_name ?? '').' '.($auth?->last_name ?? '')) ?: ($auth?->email ?? '—'));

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

    $sections = $sections ?? [];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Patient record · {{ $fullName }}</title>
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
    .section-title {
        font-size: 11px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 4px; margin-bottom: 8px;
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

    .case-card {
        margin-bottom: 12px;
        border: 0.5px solid #e5e7eb;
        border-radius: 4px;
        padding: 10px;
    }
    .case-card__head { width: 100%; margin-bottom: 6px; }
    .case-card__head td { padding: 0; border: none; }
    .case-card__title { font-size: 13px; font-weight: bold; }
    .case-card__meta { font-size: 11px; color: #6b7280; margin-bottom: 8px; }
    .case-card__empty { font-size: 12px; color: #9ca3af; }

    .note-row {
        margin-bottom: 8px;
        padding-bottom: 8px;
        border-bottom: 0.5px solid #f3f4f6;
    }
    .note-row__meta { font-size: 11px; color: #9ca3af; margin-bottom: 3px; }
    .note-row__body { font-size: 13px; }

    .footer {
        border-top: 0.5px solid #e5e7eb;
        padding-top: 8px;
        margin-top: 16px;
        font-size: 11px;
        color: #9ca3af;
        width: 100%;
    }
    .footer td { padding: 0; border: none; font-size: 11px; color: #9ca3af; }

    .muted { color: #9ca3af; }
    .empty { font-size: 12px; color: #9ca3af; font-style: italic; margin-top: 4px; }
    .sub-title { font-size: 11px; font-weight: bold; color: #6b7280; text-transform: uppercase;
                 letter-spacing: 0.05em; margin: 12px 0 6px; }

    /* Personal-info grid — explicit rows so dompdf wraps correctly */
    .info-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .info-table td {
        width: 25%; padding: 8px 12px 8px 0;
        vertical-align: top; border: none;
        border-bottom: 0.5px solid #f3f4f6;
    }
    .info-table tr:last-child td { border-bottom: none; }
    .info-table .lbl { font-size: 11px; color: #9ca3af; margin-bottom: 3px; }
    .info-table .val { font-size: 13px; color: #111; font-weight: 500; }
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
                    <div>Patient Record — Confidential</div>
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
        @if ($patient->user?->blood_type) &middot; Blood type: {{ $patient->user->blood_type }} @endif
    </div>

    {{-- Personal info --}}
    @if (in_array('personal_info', $sections, true))
        <div class="section">
            <div class="section-title">Personal information</div>
            <table class="info-table">
                <tr>
                    <td>
                        <div class="lbl">Nationality</div>
                        <div class="val">{{ \App\Domains\Patients\Enums\NationalityPreset::displayFor($patient->user?->nationality) ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Profession</div>
                        <div class="val">{{ $patient->profession ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Social status</div>
                        <div class="val">{{ $patient->marital_status ? ucfirst((string) $patient->marital_status) : '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Education</div>
                        <div class="val">{{ $patient->educational_level ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="lbl">First visit</div>
                        <div class="val">{{ $patient->first_visit_date ? Carbon::parse($patient->first_visit_date)->format('M d, Y') : '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Email</div>
                        <div class="val">{{ $user?->email ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Date of birth</div>
                        <div class="val">{{ $user?->date_of_birth ? Carbon::parse($user->date_of_birth)->format('M d, Y') : '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Family tel.</div>
                        <div class="val">@phoneDisplay($patient->family_tel, '—')</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="lbl">Mother name</div>
                        <div class="val">@if ($patient->mother_name)@arabicText($patient->mother_name)@else — @endif</div>
                    </td>
                    <td>
                        <div class="lbl">Father name</div>
                        <div class="val">@if ($patient->father_name)@arabicText($patient->father_name)@else — @endif</div>
                    </td>
                    <td>
                        <div class="lbl">Children</div>
                        <div class="val">{{ $patient->nb_children !== null ? $patient->nb_children : '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Address</div>
                        <div class="val">@if ($patient->user?->address)@arabicText($patient->user->address)@else — @endif</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="lbl">Emergency contact</div>
                        <div class="val">@if ($patient->emergency_contact_name)@arabicText($patient->emergency_contact_name)@else — @endif</div>
                    </td>
                    <td>
                        <div class="lbl">Relation</div>
                        <div class="val">@if ($patient->emergency_contact_relation)@arabicText($patient->emergency_contact_relation)@else — @endif</div>
                    </td>
                    <td>
                        <div class="lbl">Workplace</div>
                        <div class="val">@if ($patient->workplace)@arabicText($patient->workplace)@else — @endif</div>
                    </td>
                    <td>
                        <div class="lbl">Work phone</div>
                        <div class="val">@phoneDisplay($patient->work_phone, '—')</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="lbl">Insurance provider</div>
                        <div class="val">{{ $patient->insurance_provider ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Policy holder</div>
                        <div class="val">{{ $patient->insurance_holder_name ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Insurance phone</div>
                        <div class="val">@phoneDisplay($patient->insurance_phone, '—')</div>
                    </td>
                    <td>
                        <div class="lbl">Blood type</div>
                        <div class="val">{{ $patient->user?->blood_type ?: '—' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    @endif

    {{-- Patient-level referral diagnosis / family history --}}
    @if (in_array('referral', $sections, true))
        <div class="section">
            <div class="section-title">Patient-level referral fields</div>
            @if ($patient->diagnosis)
                <div class="field-block">
                    <div class="field-label">Referral diagnosis</div>
                    <div class="field-value">@arabicText($patient->diagnosis)</div>
                </div>
            @endif
            @if ($patient->family_history)
                <div class="field-block">
                    <div class="field-label">Family history</div>
                    <div class="field-value">@arabicText($patient->family_history)</div>
                </div>
            @endif
        </div>
    @endif

    {{-- Medications --}}
    @if (in_array('medications', $sections, true))
        <div class="section">
            <div class="section-title">Medications</div>
            @if ($medications->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Dosage</th>
                        <th>Frequency</th>
                        <th>Start date</th>
                        <th>End date</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($medications as $med)
                        <tr>
                            <td>@if ($med->medicationm_name)@arabicText($med->medicationm_name)@else — @endif</td>
                            <td>{{ $med->dosage ?: '—' }}</td>
                            <td>{{ $med->frequency ?: '—' }}</td>
                            <td>{{ $med->start_date ? Carbon::parse($med->start_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $med->end_date ? Carbon::parse($med->end_date)->format('M d, Y') : 'Ongoing' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No medications recorded.</div>
        @endif
        </div>
    @endif

    {{-- Medical history --}}
    @if (in_array('medical_history', $sections, true))
        <div class="section">
            <div class="section-title">Medical history</div>
            @if ($medicalHistory->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Name</th>
                        <th>Since</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($medicalHistory as $mh)
                        <tr>
                            <td>{{ filled($mh->chronic_disease) ? 'Condition' : (filled($mh->allergies) ? 'Allergy' : '—') }}</td>
                            <td>@if ($mh->chronic_disease ?: $mh->allergies)@arabicText($mh->chronic_disease ?: $mh->allergies)@else — @endif</td>
                            <td>{{ $mh->since?->format('d M Y') ?: '—' }}</td>
                            <td>@if ($mh->notes)@arabicText($mh->notes)@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No chronic conditions or allergies recorded.</div>
        @endif
        </div>
    @endif

    {{-- Surgical history --}}
    @if (in_array('surgical_history', $sections, true))
        <div class="section">
            <div class="section-title">Surgical history</div>
            @if ($surgicalHistory->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Procedure</th>
                        <th>Date</th>
                        <th>Hospital</th>
                        <th>Surgeon</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($surgicalHistory as $sh)
                        <tr>
                            <td>@if ($sh->surgery_name)@arabicText($sh->surgery_name)@else — @endif</td>
                            <td>{{ $sh->surgery_date ? Carbon::parse($sh->surgery_date)->format('M d, Y') : '—' }}</td>
                            <td>@if ($sh->hospital)@arabicText($sh->hospital)@else — @endif</td>
                            <td>@if ($sh->surgeon)@arabicText($sh->surgeon)@else — @endif</td>
                            <td>@if ($sh->notes)@arabicText($sh->notes)@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No surgical history recorded.</div>
        @endif
        </div>
    @endif

    {{-- Rehabilitation history --}}
    @if (in_array('rehabilitation', $sections, true))
        <div class="section">
            <div class="section-title">Previous rehabilitation</div>
            @if ($rehabilitation->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Condition</th>
                        <th>Treatment</th>
                        <th>Duration</th>
                        <th>Clinic</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rehabilitation as $rh)
                        <tr>
                            <td>@if ($rh->condition)@arabicText($rh->condition)@else — @endif</td>
                            <td>@if ($rh->treatment_type)@arabicText($rh->treatment_type)@else — @endif</td>
                            <td>{{ $rh->duration ?: '—' }}</td>
                            <td>@if ($rh->clinic)@arabicText($rh->clinic)@else — @endif</td>
                            <td>@if ($rh->notes)@arabicText($rh->notes)@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No previous rehabilitation recorded.</div>
        @endif
        </div>
    @endif

    {{-- Cases, sessions, examinations & documents --}}
    @if (in_array('cases', $sections, true))
        <div class="section">
            <div class="section-title">Cases, sessions, examinations &amp; documents</div>
            @if ($cases->count() > 0)
            @foreach ($cases as $case)
                @php
                    $badgeClass = match ($case->status) {
                        'active' => 'badge-green',
                        'on_hold' => 'badge-amber',
                        default => 'badge-gray',
                    };
                    $statusLabel = ucfirst(str_replace('_', ' ', (string) $case->status));
                    $physical = \App\Domains\Templates\Support\PhysicalExamSystemTemplates::summarize($case->formEntries);
                    $lifestyle = $case->lifestyles;
                    $psychological = $case->psychologicalRecords;
                @endphp
                <div class="case-card">
                    <table class="case-card__head">
                        <tr>
                            <td><span class="case-card__title">{{ $case->title ?: 'Case' }}</span></td>
                            <td style="text-align: right">
                                <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                            </td>
                        </tr>
                    </table>
                    <div class="case-card__meta">
                        @if ($case->body_area){{ $case->body_area }} @endif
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
                            <div class="field-value">{{ $case->injury_type ?: '—' }}</div>
                        </div>
                        <div class="cell">
                            <div class="field-label">Cause</div>
                            <div class="field-value">{{ $case->cause ?: '—' }}</div>
                        </div>
                    </div>
                    @if ($case->diagnose)
                        <div class="field-block">
                            <div class="field-label">Diagnosis</div>
                            <div class="field-value">{{ $case->diagnose }}</div>
                        </div>
                    @endif
                    @if ($case->referred_by_dr || $case->date_of_referral || $case->chief_complaint || $case->past_medical_history || $case->general_health_status)
                        <div class="field-block">
                            <div class="field-label">Referral &amp; background</div>
                            @if ($case->referred_by_dr || $case->date_of_referral)
                                <div class="field-block">
                                    <div class="field-label">Referral</div>
                                    <div class="field-value">
                                        @if ($case->referred_by_dr)Referred by Dr.: @arabicText($case->referred_by_dr)@else — @endif
                                        @if ($case->date_of_referral)<br>Date of referral: {{ Carbon::parse($case->date_of_referral)->format('M d, Y') }}@endif
                                    </div>
                                </div>
                            @endif
                            @if ($case->chief_complaint)
                                <div class="field-block">
                                    <div class="field-label">Chief complaint</div>
                                    <div class="field-value">@arabicText($case->chief_complaint)</div>
                                </div>
                            @endif
                            @if ($case->past_medical_history)
                                <div class="field-block">
                                    <div class="field-label">Past medical history</div>
                                    <div class="field-value">@arabicText($case->past_medical_history)</div>
                                </div>
                            @endif
                            @if ($case->general_health_status)
                                <div class="field-block">
                                    <div class="field-label">General health status</div>
                                    <div class="field-value">@arabicText($case->general_health_status)</div>
                                </div>
                            @endif
                        </div>
                    @endif
                    @if ($case->activities_personal || $case->activities_work || $case->activities_devices)
                        <div class="field-block">
                            <div class="field-label">Activities</div>
                            @if ($case->activities_personal)
                                <div class="field-block">
                                    <div class="field-label">Personal activities</div>
                                    <div class="field-value">@arabicText($case->activities_personal)</div>
                                </div>
                            @endif
                            @if ($case->activities_work)
                                <div class="field-block">
                                    <div class="field-label">Occupational / work activities</div>
                                    <div class="field-value">@arabicText($case->activities_work)</div>
                                </div>
                            @endif
                            @if ($case->activities_devices)
                                <div class="field-block">
                                    <div class="field-label">Assistive / adaptive devices</div>
                                    <div class="field-value">@arabicText($case->activities_devices)</div>
                                </div>
                            @endif
                        </div>
                    @endif
                    @if ($case->notes)
                        <div class="field-block">
                            <div class="field-label">Case notes</div>
                            <div class="field-value">{{ $case->notes }}</div>
                        </div>
                    @endif

                    <div class="sub-title">Sessions</div>
                    @if ($case->workoutSessions->count() > 0)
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
                                @foreach ($case->workoutSessions->sortBy('session_date')->values() as $i => $session)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>{{ $session->session_date ? Carbon::parse($session->session_date)->format('M d, Y') : '—' }}</td>
                                        <td>{{ $session->duration_minutes ? $session->duration_minutes.' min' : '—' }}</td>
                                        <td>{{ $session->pain_level_before !== null ? $session->pain_level_before : '—' }}</td>
                                        <td>{{ $session->pain_level_after !== null ? $session->pain_level_after : '—' }}</td>
                                        <td>{{ $session->progression_evaluation ?: '—' }}</td>
                                        <td>{{ $session->notes ? \Illuminate\Support\Str::limit($session->notes, 120) : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @foreach ($case->workoutSessions->sortBy('session_date')->values() as $i => $session)
                            @if ($session->sessionExercises->count() > 0)
                                <div class="sub-title">Session {{ $i + 1 }} exercises ({{ $session->session_date?->format('M d, Y') ?? '—' }})</div>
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
                                                <td>{{ $se->exercise?->name ?? '—' }}</td>
                                                <td>{{ $se->sets ?? '—' }}</td>
                                                <td>{{ $se->reps ?? '—' }}</td>
                                                <td>{{ $se->notes ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        @endforeach
                    @else
                        <div class="case-card__empty">No sessions recorded.</div>
                    @endif

                    @if ($physical['has_any_data'])
                        <div class="sub-title">Physical examination</div>
                        <table style="margin-bottom:8px;">
                            <tbody>
                                <tr>
                                    <td style="width:28%;font-size:11px;color:#9ca3af;">Pain (0–10)</td>
                                    <td>{{ $physical['pain_level'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Inspection</td>
                                    <td>{{ $physical['inspection'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Palpation</td>
                                    <td>{{ $physical['palpation'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">ROM / strength</td>
                                    <td>{{ $physical['rom_strength_recorded'] ? 'ROM & strength recorded' : '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Medications (problem)</td>
                                    <td>{{ $physical['medications_for_problem'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Functional limits</td>
                                    <td>{{ $physical['functional_limitations'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Sensory / motor / reflexes</td>
                                    <td>{{ $physical['sensory_motor_reflexes'] ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="font-size:11px;color:#9ca3af;">Ergo &amp; gait</td>
                                    <td>{{ $physical['ergo_gait'] ?? '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    @endif

                    @if ($lifestyle->count() > 0)
                        <div class="sub-title">Lifestyle assessment</div>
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
                                        <td>{{ $row->work_type ?: '—' }}</td>
                                        <td>{{ $row->sleep_quality ?: '—' }}</td>
                                        <td>{{ $row->diet_quality ?: '—' }}</td>
                                        <td>{{ $row->smoking ?: '—' }}</td>
                                        <td>{{ $row->alcohol ?: '—' }}</td>
                                        <td>{{ $row->notes ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif

                    @if ($psychological->count() > 0)
                        <div class="sub-title">Psychological assessment</div>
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
                                        <td>{{ $row->mental_barriers ?: '—' }}</td>
                                        <td>{{ $row->compliance_level ?: '—' }}</td>
                                        <td>{{ $row->notes ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif

                    @if ($case->documents->count() > 0)
                        <div class="sub-title">Documents</div>
                        <table>
                            <thead>
                                <tr>
                                    <th>File name</th>
                                    <th>Category</th>
                                    <th>Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($case->documents as $doc)
                                    <tr>
                                        <td>{{ $doc->file_name ?: '—' }}</td>
                                        <td>{{ $doc->category ?: '—' }}</td>
                                        <td>{{ $doc->file_type ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endforeach
            @else
                <div class="empty">No cases recorded.</div>
            @endif
        </div>
    @endif

    {{-- Clinical notes & assessment forms --}}
    @if (in_array('notes', $sections, true))
        <div class="section">
            <div class="section-title">Clinical notes &amp; assessment forms</div>
            @if ($patient->note)
                <div class="note-row">
                    <div class="note-row__meta">Profile note · {{ $patient->updated_at ? Carbon::parse($patient->updated_at)->format('M d, Y') : '' }}</div>
                    <div class="note-row__body">{{ $patient->note }}</div>
                </div>
            @endif
            @if (($formEntries ?? collect())->count() > 0)
                @foreach ($formEntries as $entry)
                    <div class="note-row">
                        <div class="note-row__meta">
                            {{ $entry->template?->name ?? 'Assessment form' }}
                            · {{ $entry->filled_at ? Carbon::parse($entry->filled_at)->format('M d, Y') : '—' }}
                            @if ($entry->injury)
                                · Case: {{ $entry->injury->title ?? 'Case #'.$entry->injury_id }}
                            @endif
                            @if ($entry->session)
                                · Session {{ $entry->session->session_date?->format('M d, Y') ?? '' }}
                            @endif
                        </div>
                        @if ($entry->answers->count() > 0)
                            <table style="margin-top:6px;">
                                <tbody>
                                    @foreach ($entry->answers as $answer)
                                        <tr>
                                            <td style="width:35%;font-size:11px;color:#9ca3af;padding:4px 8px 4px 0;vertical-align:top;">
                                                {{ $answer->templateField?->label ?? 'Field' }}
                                            </td>
                                            <td style="font-size:12px;padding:4px 0;">{{ $answer->templateField !== null ? app(\App\Domains\Templates\Services\FormEntryService::class)->displayValue($answer->templateField, (string) $answer->value) : ($answer->value ?: '—') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="note-row__body muted">No answers recorded.</div>
                        @endif
                    </div>
                @endforeach
            @elseif (! $patient->note)
                <div class="empty">No clinical notes or assessment forms recorded.</div>
            @endif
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
