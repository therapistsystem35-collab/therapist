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

    .note-line { font-size: 9px; color: #6b7280; padding: 3px 0 0; }

    /* The no-show grid carries up to 15 columns, so it needs its own smaller
       type and tighter padding to stay inside A4 portrait. */
    .heat-table { font-size: 8px; }
    .heat-table th, .heat-table td { padding: 3px 2px; text-align: center; }
    .heat-table th:first-child, .heat-table td:first-child { text-align: left; }
</style>
</head>
<body>
<div class="page">
    @component('exports.partials.document-header', [
        'rightClass' => 'header-right',
        'logoCellWidth' => '180px',
        'logoDataUri' => $logoDataUri ?? '',
    ])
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
                    <div class="summary-label">Sessions confirmed</div>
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
                    <div class="summary-value">{{ $statCards['sessions_in_period'] ?? 0 }}</div>
                    <div class="summary-label">Appointments held</div>
                </td>
            </tr>
        </table>
        <p class="completion-line">
            Sessions confirmed counts appointment records created in the period.
            Appointments held counts appointments dated in the period that were marked completed.
        </p>
    </div>
    @endif

    <div class="section">
        <div class="section-title">Appointments by status</div>
        <table>
            <thead>
                <tr><th>Period</th><th>Completed</th><th>Missed</th><th>Cancelled</th></tr>
            </thead>
            <tbody>
                @forelse ($appointmentsByStatus['labels'] ?? [] as $i => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $appointmentsByStatus['completed'][$i] ?? 0 }}</td>
                        <td>{{ $appointmentsByStatus['missed'][$i] ?? 0 }}</td>
                        <td>{{ $appointmentsByStatus['cancelled'][$i] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">No data for this period</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (($clinicalPainChange ?? null) !== null)
    <div class="section">
        <div class="section-title">Pain relief vs lasting change</div>
        @if (($clinicalPainChange['has_data'] ?? false) === true)
            <table>
                <thead><tr><th>Measure</th><th>Value</th><th>Based on</th></tr></thead>
                <tbody>
                    <tr>
                        <td>Relief within a session (mean drop, 0–10)</td>
                        <td>{{ $clinicalPainChange['relief'] !== null ? number_format((float) $clinicalPainChange['relief'], 1).' points' : 'Not enough sessions' }}</td>
                        <td>{{ $clinicalPainChange['relief_sessions'] }} scored sessions (a figure needs {{ $clinicalPainChange['min_sessions'] }})</td>
                    </tr>
                    <tr>
                        <td>Change across a case (median, first to latest session)</td>
                        <td>{{ $clinicalPainChange['lasting'] !== null ? number_format((float) $clinicalPainChange['lasting'], 1).' points' : 'Not enough cases' }}</td>
                        <td>{{ $clinicalPainChange['lasting_cases'] }} cases with 2+ scored sessions (a figure needs {{ $clinicalPainChange['min_cases'] }})</td>
                    </tr>
                </tbody>
            </table>
            @if (filled($clinicalPainChange['reading'] ?? null))
                <p class="completion-line">{{ $clinicalPainChange['reading'] }}</p>
            @endif
        @else
            <p class="completion-line">No scored sessions in this period.</p>
        @endif
        <p class="note-line">
            Self-reported pain before and after each session. It shows how patients felt, not function or what caused a change.
        </p>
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

    @if ($caseCompletionRate !== null)
    <div class="section">
        <div class="section-title">Case completion rate</div>
        <p class="completion-line">
            {{ $caseCompletionRate['closed_this_period'] ?? 0 }} cases closed
            out of {{ $caseCompletionRate['caseload_in_period'] ?? 0 }} cases in period
            ({{ number_format((float) ($caseCompletionRate['rate'] ?? 0), 1) }}%)
            — {{ $caseCompletionRate['trend_display'] ?? '' }}.
        </p>
    </div>
    @endif

    @if ($remindersSentStat !== null && $remindersSent !== null)
    <div class="section">
        <div class="section-title">WhatsApp reminders sent</div>
        <p class="completion-line">
            {{ $remindersSentStat['count'] ?? 0 }} reminders for appointments dated in this period
            ({{ $remindersSentStat['trend'] ?? '0' }} vs the previous period), counted on the
            appointment date rather than the day the reminder went out.
        </p>
        <p class="note-line">
            Sending is what is recorded here. Delivery to the patient's phone is not tracked.
        </p>
        <table>
            <thead>
                <tr><th>Period</th><th>Reminders sent</th></tr>
            </thead>
            <tbody>
                @forelse ($remindersSent['labels'] ?? [] as $i => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $remindersSent['sent'][$i] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2">No reminders sent in this period</td></tr>
                @endforelse
            </tbody>
        </table>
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

    @if ($noShowBySlot !== null)
    <div class="section">
        <div class="section-title">No-show rate by weekday and hour</div>
        <p class="completion-line">
            @if (($noShowBySlot['overall_rate'] ?? null) !== null)
                {{ $noShowBySlot['overall_rate'] }}% overall —
                {{ $noShowBySlot['missed'] ?? 0 }} missed of {{ $noShowBySlot['rated'] ?? 0 }}.
            @else
                Not enough appointments to calculate a rate —
                {{ $noShowBySlot['missed'] ?? 0 }} missed of {{ $noShowBySlot['rated'] ?? 0 }}
                (a rate needs {{ $noShowBySlot['min_sample'] ?? 0 }}).
            @endif
        </p>
        <p class="note-line">
            Missed ÷ (missed + completed).
            A percentage is only shown once a cell, a day or the period reaches
            {{ $noShowBySlot['min_sample'] ?? 0 }} such appointments; below that the raw
            missed/rated counts are shown instead. Weeks run Monday to Sunday.
        </p>
        @if (($noShowBySlot['has_data'] ?? false) === true)
        <table class="heat-table">
            <thead>
                <tr>
                    <th>Day</th>
                    @foreach ($noShowBySlot['hours'] ?? [] as $hour)
                        <th>{{ $hour['label'] }}</th>
                    @endforeach
                    <th>Day total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($noShowBySlot['rows'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['day'] }}</td>
                        @foreach ($row['cells'] as $cell)
                            <td>
                                @if ($cell['rate'] !== null)
                                    {{ $cell['rate'] }}%
                                @elseif ($cell['rated'] > 0)
                                    {{ $cell['missed'] }}/{{ $cell['rated'] }}
                                @endif
                            </td>
                        @endforeach
                        <td>
                            @if ($row['rate'] !== null)
                                {{ $row['rate'] }}%
                            @elseif ($row['rated'] > 0)
                                {{ $row['rated'] }} rated
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
    @endif

    @if ($bookingLeadTime !== null)
    <div class="section">
        <div class="section-title">Booking lead time</div>
        <p class="completion-line">
            @if (($bookingLeadTime['median_days'] ?? null) !== null)
                Median {{ $bookingLeadTime['median_days'] }}
                {{ \Illuminate\Support\Str::plural('day', (int) $bookingLeadTime['median_days']) }}
                · {{ $bookingLeadTime['same_day_share'] ?? 0 }}% same day
                · {{ $bookingLeadTime['total'] ?? 0 }} bookings.
            @else
                No bookings dated in this period.
            @endif
        </p>
        <p class="note-line">
            Days between booking and the appointment date; rescheduled appointments are measured
            to their current date.{{ ($bookingLeadTime['backdated'] ?? 0) > 0 ? ' '.$bookingLeadTime['backdated'].' logged after the fact and excluded.' : '' }}
        </p>
        <table>
            <thead>
                <tr><th>Lead time</th><th>Bookings</th></tr>
            </thead>
            <tbody>
                @forelse ($bookingLeadTime['labels'] ?? [] as $i => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $bookingLeadTime['counts'][$i] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2">No bookings in this period</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($unbookedPatients !== null)
    <div class="section">
        <div class="section-title">Mid-treatment, nothing booked</div>
        <p class="completion-line">
            Open cases with no upcoming appointment, as of the generation date.
            This list is not scoped to the reporting period.
        </p>
        <table>
            <thead>
                <tr>
                    <th>Patient</th>
                    <th>File No</th>
                    <th>Last Activity</th>
                    <th>Days Since</th>
                    <th>Open Cases</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($unbookedPatients as $patient)
                    <tr>
                        <td>{{ $patient['full_name'] ?? '' }}</td>
                        <td>{{ $patient['file_no'] ?? '—' }}</td>
                        <td>{{ $patient['last_session_date'] ?? '—' }}</td>
                        <td>{{ $patient['days_inactive'] ?? 0 }}</td>
                        <td>{{ $patient['open_cases_count'] ?? 0 }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Every patient with an open case has a next appointment</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($exerciseUsage !== null)
    <div class="section">
        <div class="section-title">Exercise library usage</div>
        <table>
            <thead>
                <tr><th>Exercise</th><th>Times prescribed</th><th>Patients</th></tr>
            </thead>
            <tbody>
                @forelse ($exerciseUsage['rows'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['times_prescribed'] }}</td>
                        <td>{{ $row['patients'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No exercises prescribed in this period</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($bodyAreas !== null)
    <div class="section">
        <div class="section-title">Body areas of new cases</div>
        <table>
            <thead>
                <tr><th>Body area</th><th>Cases opened</th></tr>
            </thead>
            <tbody>
                @forelse ($bodyAreas['rows'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['body_area'] }}</td>
                        <td>{{ $row['count'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2">No cases with a body area recorded in this period</td></tr>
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
