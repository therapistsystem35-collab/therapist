{{-- Patient record PDF export. Rendered by dompdf — pure HTML + inline CSS only.
     dompdf does not support external CSS, modern flexbox, or grid (use table layout).
     The Logo MUST be referenced via public_path(), not asset()/url(). --}}
@php
    use Carbon\Carbon;

    $user = $patient->user;
    $auth = auth()->user();
    $generatedBy = trim(($auth?->first_name ?? '').' '.($auth?->last_name ?? '')) ?: ($auth?->email ?? '—');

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
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #111; }

    .page { padding: 32px 36px; }

    .header { width: 100%; border-bottom: 1.5px solid #1a56db; padding-bottom: 12px; margin-bottom: 16px; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: 90px; height: auto; }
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
                    @if (file_exists(public_path('Images/Logo.png')))
                        <img src="{{ public_path('Images/Logo.png') }}" class="logo" alt="TheraLink">
                    @endif
                </td>
                <td class="clinic-info">
                    <div class="clinic-name">TheraLink Clinic</div>
                    <div>Physiotherapy Department</div>
                    <div>Patient Record — Confidential</div>
                    <div>Generated: {{ now()->format('M d, Y') }}</div>
                    <div>By: {{ $generatedBy }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Patient identity --}}
    <div class="patient-name">{{ $fullName !== '' ? $fullName : '—' }}</div>
    <div class="patient-meta">
        File No: {{ $patient->file_no ?? '—' }}
        @if ($age !== null) &middot; Age {{ $age }} @endif
        &middot; {{ $genderDisplay }}
        @if ($user?->phone) &middot; {{ $user->phone }} @endif
        @if ($patient->blood_type) &middot; Blood type: {{ $patient->blood_type }} @endif
    </div>

    {{-- Personal info --}}
    @if (in_array('personal_info', $sections, true))
        <div class="section">
            <div class="section-title">Personal information</div>
            <table class="info-table">
                <tr>
                    <td>
                        <div class="lbl">Nationality</div>
                        <div class="val">{{ $patient->nationality ?: '—' }}</div>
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
                        <div class="val">{{ $patient->family_tel ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="lbl">Mother name</div>
                        <div class="val">{{ $patient->mother_name ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Father name</div>
                        <div class="val">{{ $patient->father_name ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Children</div>
                        <div class="val">{{ $patient->nb_children !== null ? $patient->nb_children : '—' }}</div>
                    </td>
                    <td>
                        <div class="lbl">Address</div>
                        <div class="val">{{ $patient->address ?: '—' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    @endif

    {{-- Referral & diagnosis --}}
    @if (in_array('referral', $sections, true))
        <div class="section">
            <div class="section-title">Referral &amp; diagnosis</div>
            <div class="grid-2">
                <div class="cell">
                    <div class="field-label">Referred by</div>
                    <div class="field-value">{{ $patient->reffered_by ?: '—' }}</div>
                </div>
                <div class="cell">
                    <div class="field-label">Referral date</div>
                    <div class="field-value">{{ $patient->referred_date ? Carbon::parse($patient->referred_date)->format('M d, Y') : '—' }}</div>
                </div>
            </div>
            @if ($patient->diagnosis)
                <div class="field-block">
                    <div class="field-label">Diagnosis</div>
                    <div class="field-value">{{ $patient->diagnosis }}</div>
                </div>
            @endif
            @if ($patient->note)
                <div class="field-block">
                    <div class="field-label">Clinical note</div>
                    <div class="field-value">{{ $patient->note }}</div>
                </div>
            @endif
        </div>
    @endif

    {{-- Medications --}}
    @if (in_array('medications', $sections, true) && $medications->count() > 0)
        <div class="section">
            <div class="section-title">Medications</div>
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
                            <td>{{ $med->medicationm_name ?: '—' }}</td>
                            <td>{{ $med->dosage ?: '—' }}</td>
                            <td>{{ $med->frequency ?: '—' }}</td>
                            <td>{{ $med->start_date ? Carbon::parse($med->start_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $med->end_date ? Carbon::parse($med->end_date)->format('M d, Y') : 'Ongoing' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Medical history --}}
    @if (in_array('medical_history', $sections, true) && $medicalHistory->count() > 0)
        <div class="section">
            <div class="section-title">Medical history</div>
            <table>
                <thead>
                    <tr>
                        <th>Chronic disease</th>
                        <th>Allergies</th>
                        <th>Family history</th>
                        <th>Smoking</th>
                        <th>Alcohol</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($medicalHistory as $mh)
                        <tr>
                            <td>{{ $mh->chronic_disease ?: '—' }}</td>
                            <td>{{ $mh->allergies ?: '—' }}</td>
                            <td>{{ $mh->family_history ?: '—' }}</td>
                            <td>{{ $mh->smoking_status ?: '—' }}</td>
                            <td>{{ $mh->alchohol_use ?: '—' }}</td>
                            <td>{{ $mh->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Surgical history --}}
    @if (in_array('surgical_history', $sections, true) && $surgicalHistory->count() > 0)
        <div class="section">
            <div class="section-title">Surgical history</div>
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
                            <td>{{ $sh->surgery_name ?: '—' }}</td>
                            <td>{{ $sh->surgery_date ? Carbon::parse($sh->surgery_date)->format('M d, Y') : '—' }}</td>
                            <td>{{ $sh->hospital ?: '—' }}</td>
                            <td>{{ $sh->surgeon ?: '—' }}</td>
                            <td>{{ $sh->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Rehabilitation history --}}
    @if (in_array('rehabilitation', $sections, true) && $rehabilitation->count() > 0)
        <div class="section">
            <div class="section-title">Previous rehabilitation</div>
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
                            <td>{{ $rh->condition ?: '—' }}</td>
                            <td>{{ $rh->treatment_type ?: '—' }}</td>
                            <td>{{ $rh->duration ?: '—' }}</td>
                            <td>{{ $rh->clinic ?: '—' }}</td>
                            <td>{{ $rh->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Cases & sessions --}}
    @if (in_array('cases', $sections, true) && $cases->count() > 0)
        <div class="section">
            <div class="section-title">Cases &amp; sessions</div>
            @foreach ($cases as $case)
                @php
                    $badgeClass = match ($case->status) {
                        'active' => 'badge-green',
                        'on_hold' => 'badge-amber',
                        default => 'badge-gray',
                    };
                    $statusLabel = ucfirst(str_replace('_', ' ', (string) $case->status));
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
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="case-card__empty">No sessions recorded.</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Clinical note (single patient-level note) --}}
    @if (in_array('notes', $sections, true) && $patient->note)
        <div class="section">
            <div class="section-title">Clinical notes</div>
            <div class="note-row">
                <div class="note-row__meta">{{ $patient->updated_at ? Carbon::parse($patient->updated_at)->format('M d, Y') : '' }}</div>
                <div class="note-row__body">{{ $patient->note }}</div>
            </div>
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
