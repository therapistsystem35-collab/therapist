{{-- Patient-portal single-session report PDF. Rendered by dompdf — pure HTML + inline CSS only.
     On-demand render; not stored to disk. --}}
@php
    use Carbon\Carbon;

    $fullName = trim(implode(' ', array_filter([
        $patientUser?->first_name,
        $patientUser?->middle_name,
        $patientUser?->last_name,
    ])));

    $therapistName = \App\Domains\Users\Presenters\UserNamePresenter::format($therapist) ?: '—';
    $clinicAddress = $therapistProfile?->clinic_address;
    $licenseNb = $therapistProfile?->license_nb;

    $sessionDateLabel = $session->session_date
        ? Carbon::parse($session->session_date)->format('M d, Y')
        : '—';

    $formatDurationSeconds = static function (?int $seconds): string {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds < 60) {
            return $seconds.' sec';
        }

        $minutes = intdiv($seconds, 60);
        $remainder = $seconds % 60;

        if ($remainder === 0) {
            return $minutes.' min';
        }

        return $minutes.' min '.$remainder.' sec';
    };

    $formatPain = static function (mixed $level): string {
        if ($level === null) {
            return '—';
        }

        return ((int) $level).'/10';
    };
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Session report · {{ $sessionDateLabel }}</title>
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

    .stat-grid { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .stat-grid td {
        width: 50%;
        padding: 10px 12px 10px 0;
        vertical-align: top;
        border: none;
    }
    .stat-card {
        border: 0.5px solid #e5e7eb;
        border-radius: 4px;
        padding: 10px 12px;
        min-height: 58px;
    }
    .stat-card .lbl { font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; }
    .stat-card .val { font-size: 15px; font-weight: 600; color: #111; }

    table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: 5px 6px;
         border-bottom: 0.5px solid #e5e7eb; font-size: 11px; }
    td { padding: 6px; border-bottom: 0.5px solid #f3f4f6; color: #111; vertical-align: top; }

    .note-box {
        border: 0.5px solid #e5e7eb;
        border-radius: 4px;
        padding: 12px;
        font-size: 13px;
        line-height: 1.6;
        color: #374151;
    }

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
                    <div class="doc-label">Session report</div>
                    <div>Session {{ $sessionNumber }} of {{ $totalSessions }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Patient + case identity --}}
    <div class="case-title">{{ $case?->title ?: 'Untitled case' }}</div>
    <div class="case-meta">
        {{ $fullName !== '' ? $fullName : '—' }}
        @if ($patientUser?->date_of_birth)
            &middot; DOB {{ Carbon::parse($patientUser->date_of_birth)->format('M d, Y') }}
        @endif
    </div>

    {{-- Session stats --}}
    <div class="section">
        <div class="section-title">Session overview</div>
        <table class="stat-grid">
            <tr>
                <td>
                    <div class="stat-card">
                        <div class="lbl">Date</div>
                        <div class="val">{{ $sessionDateLabel }}</div>
                    </div>
                </td>
                <td>
                    <div class="stat-card">
                        <div class="lbl">Duration</div>
                        <div class="val">{{ $session->duration_minutes !== null ? $session->duration_minutes.' min' : '—' }}</div>
                    </div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="stat-card">
                        <div class="lbl">Pain before</div>
                        <div class="val">{{ $formatPain($session->pain_level_before) }}</div>
                    </div>
                </td>
                <td>
                    <div class="stat-card">
                        <div class="lbl">Pain after</div>
                        <div class="val">{{ $formatPain($session->pain_level_after) }}</div>
                    </div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="stat-card">
                        <div class="lbl">Status</div>
                        <div class="val">Completed</div>
                    </div>
                </td>
                <td></td>
            </tr>
        </table>
    </div>

    {{-- Exercises --}}
    <div class="section">
        <div class="section-title">Exercises</div>
        @if ($session->sessionExercises->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>Exercise</th>
                        <th>Sets</th>
                        <th>Reps</th>
                        <th>Duration</th>
                        <th>Equipment</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($session->sessionExercises as $row)
                        <tr>
                            <td>{{ $row->exercise?->name ?: '—' }}</td>
                            <td>{{ $row->sets !== null ? $row->sets : '—' }}</td>
                            <td>{{ $row->reps !== null ? $row->reps : '—' }}</td>
                            <td>{{ $formatDurationSeconds($row->duration_seconds) }}</td>
                            <td>{{ $row->eequipment ?: '—' }}</td>
                            <td>{{ $row->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No exercises assigned for this session.</div>
        @endif
    </div>

    {{-- Therapist note --}}
    @if (filled($session->notes))
        <div class="section">
            <div class="section-title">Therapist note</div>
            <div class="note-box">{{ $session->notes }}</div>
        </div>
    @endif

    {{-- Footer --}}
    <table class="footer">
        <tr>
            <td>
                This session report is generated on demand from your therapist's records.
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
