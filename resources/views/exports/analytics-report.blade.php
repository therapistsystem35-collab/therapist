{{-- Analytics PDF export — dompdf: inline CSS only, table layouts. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>TheraLink Analytics Report</title>
<style>
    @include('exports.partials.base-styles', [
        'accent' => '#1a6b9e',
        'bodyFontSize' => '11px',
        'bodyColor' => '#111827',
        'logoWidth' => '160px',
        'pagePadding' => '28px 32px 40px',
        'sectionMb' => '14px',
        'sectionTitleSize' => '10px',
        'tableFontSize' => '10px',
        'thFontSize' => '9px',
        'thPad' => '4px 6px',
        'tdPad' => '5px 6px',
        'headerPadBottom' => '10px',
        'headerMarginBottom' => '14px',
    ])

    .meta { font-size: 10px; color: #6b7280; margin-bottom: 16px; line-height: 1.6; }

    .summary-table td { width: 25%; text-align: center; padding: 8px 4px; }
    .summary-value { font-size: 18px; font-weight: bold; color: #111827; }
    .summary-label { font-size: 9px; color: #9ca3af; margin-top: 2px; }

    .two-col { width: 100%; }
    .two-col td { width: 50%; vertical-align: top; padding-right: 8px; }
    .two-col td + td { padding-right: 0; padding-left: 8px; }

    .completion-line { font-size: 12px; color: #111827; padding: 6px 0; }
</style>
</head>
<body>
<div class="page">
    @component('exports.partials.document-header', ['rightClass' => 'header-right', 'logoCellWidth' => '100px'])
        <div class="title">Analytics Report</div>
        <div class="therapist">{{ $therapistName }}</div>
    @endcomponent

    <div class="meta">
        <strong>Period:</strong> {{ $data['from']->format('M d, Y') }} – {{ $data['to']->format('M d, Y') }}<br>
        <strong>Generated:</strong> {{ $generatedAt }}
    </div>

    @if ($statCards !== null)
    <div class="section">
        <div class="section-title">Summary</div>
        <table class="summary-table">
            <tr>
                <td>
                    <div class="summary-value">{{ $statCards['sessions_completed'] ?? 0 }}</div>
                    <div class="summary-label">Sessions completed</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['active_patients'] ?? 0 }}</div>
                    <div class="summary-label">Active patients</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['new_patients'] ?? 0 }}</div>
                    <div class="summary-label">New patients</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['sessions_in_period'] ?? $statCards['sessions_this_week'] ?? 0 }}</div>
                    <div class="summary-label">Sessions in period</div>
                </td>
            </tr>
        </table>
    </div>
    @endif

    <div class="section">
        <div class="section-title">Appointments booked vs completed</div>
        <table>
            <thead>
                <tr><th>Period</th><th>Booked</th><th>Completed</th></tr>
            </thead>
            <tbody>
                @forelse ($bookedVsCompleted['labels'] ?? [] as $i => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $bookedVsCompleted['booked'][$i] ?? 0 }}</td>
                        <td>{{ $bookedVsCompleted['completed'][$i] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No data for this period</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($appointmentStatus !== null)
    <div class="section">
        <div class="section-title">Appointment status</div>
        <table>
            <thead>
                <tr><th>Status</th><th>Count</th><th>%</th></tr>
            </thead>
            <tbody>
                @foreach ($appointmentStatus['legend'] ?? [] as $item)
                    @php
                        $statusLabel = ($item['label'] ?? '') === 'No-show' ? 'Missed' : ($item['label'] ?? '');
                        $statusKey = match ($item['label'] ?? '') {
                            'Completed' => 'completed',
                            'Missed', 'No-show' => 'noshow',
                            'Cancelled' => 'cancelled',
                            'Scheduled' => 'scheduled',
                            default => strtolower((string) ($item['label'] ?? '')),
                        };
                        $statusCount = $appointmentStatus['counts'][$statusKey] ?? 0;
                    @endphp
                    <tr>
                        <td>{{ $statusLabel }}</td>
                        <td>{{ $statusCount }}</td>
                        <td>{{ $item['pct'] ?? 0 }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    @if ($casesOpenedVsClosed !== null)
    <div class="section">
        <div class="section-title">Cases opened vs closed</div>
        <table>
            <thead>
                <tr><th>Period</th><th>Opened</th><th>Closed</th></tr>
            </thead>
            <tbody>
                @forelse ($casesOpenedVsClosed['labels'] ?? [] as $i => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $casesOpenedVsClosed['opened'][$i] ?? 0 }}</td>
                        <td>{{ $casesOpenedVsClosed['closed'][$i] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No data for this period</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($bodyAreas !== null || $caseSeverity !== null)
    <div class="section">
        <table class="two-col">
            <tr>
                @if ($bodyAreas !== null)
                <td>
                    <div class="section-title">Body areas treated</div>
                    <table>
                        <thead><tr><th>Area</th><th>Cases</th></tr></thead>
                        <tbody>
                            @forelse ($bodyAreas['labels'] ?? [] as $i => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>{{ $bodyAreas['counts'][$i] ?? 0 }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2">No data</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
                @endif
                @if ($caseSeverity !== null)
                <td>
                    <div class="section-title">Case severity</div>
                    <table>
                        <thead><tr><th>Severity</th><th>Count</th><th>%</th></tr></thead>
                        <tbody>
                            @foreach ($caseSeverity['legend'] ?? [] as $i => $item)
                                <tr>
                                    <td>{{ $item['label'] ?? '' }}</td>
                                    <td>{{ $caseSeverity['counts'][$i] ?? 0 }}</td>
                                    <td>{{ $item['pct'] ?? 0 }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
                @endif
            </tr>
        </table>
    </div>
    @endif

    @if ($caseCompletionRate !== null)
    <div class="section">
        <div class="section-title">Case completion rate</div>
        <p class="completion-line">
            {{ $caseCompletionRate['closed_this_period'] ?? 0 }} cases closed
            out of {{ $caseCompletionRate['caseload_in_period'] ?? 0 }} cases in period
            ({{ number_format((float) ($caseCompletionRate['rate'] ?? 0), 1) }}%)
            — {{ $caseCompletionRate['total_active'] ?? 0 }} currently active.
        </p>
    </div>
    @endif

    @if ($busiestDays !== null || $peakHours !== null)
    <div class="section">
        <table class="two-col">
            <tr>
                @if ($busiestDays !== null)
                <td>
                    <div class="section-title">Busiest days</div>
                    <table>
                        <thead><tr><th>Day</th><th>Sessions</th></tr></thead>
                        <tbody>
                            @foreach ($busiestDays['labels'] ?? [] as $i => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>{{ $busiestDays['counts'][$i] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
                @endif
                @if ($peakHours !== null)
                <td>
                    <div class="section-title">Peak hours</div>
                    <table>
                        <thead><tr><th>Hour</th><th>Appointments</th></tr></thead>
                        <tbody>
                            @foreach ($peakHours['labels'] ?? [] as $i => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>{{ $peakHours['counts'][$i] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
                @endif
            </tr>
        </table>
    </div>
    @endif

    @if ($inactivePatients !== null)
    <div class="section">
        <div class="section-title">Inactive patients</div>
        <table>
            <thead>
                <tr>
                    <th>Patient</th>
                    <th>File No</th>
                    <th>Last Session</th>
                    <th>Days Inactive</th>
                    <th>Open Cases</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($inactivePatients as $patient)
                    <tr>
                        <td>{{ $patient['full_name'] ?? '' }}</td>
                        <td>{{ $patient['file_no'] ?? '—' }}</td>
                        <td>{{ $patient['last_session_date'] ?? '—' }}</td>
                        <td>{{ $patient['days_inactive'] ?? 0 }}</td>
                        <td>{{ $patient['open_cases_count'] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No inactive patients flagged</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</div>

@include('exports.partials.footer-fixed', [
    'text' => 'Generated by TheraLink · '.$generatedAt.' · Confidential',
])
</body>
</html>
