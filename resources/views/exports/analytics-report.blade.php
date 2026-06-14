{{-- Analytics PDF export — dompdf: inline CSS only, table layouts. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>TheraLink Analytics Report</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }

    .page { padding: 28px 32px 40px; }

    .header { width: 100%; border-bottom: 1.5px solid #1a7abf; padding-bottom: 10px; margin-bottom: 14px; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: 80px; height: auto; }
    .header-right { text-align: right; font-size: 10px; color: #6b7280; line-height: 1.5; }
    .header-right .title { font-size: 16px; font-weight: bold; color: #111827; }
    .header-right .therapist { font-size: 12px; color: #374151; font-weight: 600; margin-top: 4px; }

    .meta { font-size: 10px; color: #6b7280; margin-bottom: 16px; line-height: 1.6; }

    .section { margin-bottom: 14px; page-break-inside: avoid; }
    .section-title {
        font-size: 10px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 3px; margin-bottom: 6px;
    }

    table { width: 100%; border-collapse: collapse; font-size: 10px; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: 4px 6px;
         border-bottom: 0.5px solid #e5e7eb; font-size: 9px; }
    td { padding: 5px 6px; border-bottom: 0.5px solid #f3f4f6; color: #111827; vertical-align: top; }

    .summary-table td { width: 25%; text-align: center; padding: 8px 4px; }
    .summary-value { font-size: 18px; font-weight: bold; color: #111827; }
    .summary-label { font-size: 9px; color: #9ca3af; margin-top: 2px; }

    .two-col { width: 100%; }
    .two-col td { width: 50%; vertical-align: top; padding-right: 8px; }
    .two-col td + td { padding-right: 0; padding-left: 8px; }

    .completion-line { font-size: 12px; color: #111827; padding: 6px 0; }

    .footer {
        position: fixed; bottom: 0; left: 0; right: 0;
        text-align: center; font-size: 8px; color: #9ca3af;
        padding: 8px 32px;
    }
</style>
</head>
<body>
<div class="page">
    <div class="header">
        <table class="header-table">
            <tr>
                <td style="width: 100px;">
                    @if ($logoDataUri !== '')
                        <img src="{{ $logoDataUri }}" class="logo" alt="TheraLink">
                    @endif
                </td>
                <td class="header-right">
                    <div class="title">Analytics Report</div>
                    <div class="therapist">{{ $therapistName }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="meta">
        <strong>Period:</strong> {{ $data['from']->format('M d, Y') }} – {{ $data['to']->format('M d, Y') }}<br>
        <strong>Generated:</strong> {{ $generatedAt }}
    </div>

    <div class="section">
        <div class="section-title">Summary</div>
        <table class="summary-table">
            <tr>
                <td>
                    <div class="summary-value">{{ $statCards['sessions_completed'] ?? 0 }}</div>
                    <div class="summary-label">Sessions completed</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['total_patients'] ?? 0 }}</div>
                    <div class="summary-label">Total patients</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['new_patients'] ?? 0 }}</div>
                    <div class="summary-label">New patients</div>
                </td>
                <td>
                    <div class="summary-value">{{ $statCards['noshow_rate_display'] ?? '0%' }}</div>
                    <div class="summary-label">No-show rate</div>
                </td>
            </tr>
        </table>
    </div>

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

    <div class="section">
        <table class="two-col">
            <tr>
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
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Case completion rate</div>
        <p class="completion-line">
            {{ $caseCompletionRate['closed_this_period'] ?? 0 }} cases closed
            out of {{ $caseCompletionRate['caseload_in_period'] ?? 0 }} cases in period
            ({{ number_format((float) ($caseCompletionRate['rate'] ?? 0), 1) }}%)
            — {{ $caseCompletionRate['total_active'] ?? 0 }} currently active.
        </p>
    </div>

    <div class="section">
        <table class="two-col">
            <tr>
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
            </tr>
        </table>
    </div>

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
</div>

<div class="footer">
    Generated by TheraLink · {{ $generatedAt }} · Confidential
</div>
</body>
</html>
