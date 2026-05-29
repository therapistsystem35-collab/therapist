<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Week Schedule</title>
    {{--
        Styling notes for dompdf:
        - DejaVu Sans is the only font dompdf bundles with reliable UTF-8
          coverage out of the box, so it's the safe default for non-ASCII
          patient names ("José", "Aïsha", etc.) and for the en-dash in the
          week label.
        - `page-break-inside: avoid` on each day-block keeps a single day's
          table from being split across pages — receptionists scan by day,
          and a half-day on page 1, half on page 2 is unreadable.
        - All sizes are in px; dompdf supports them and they survive A4
          portrait rendering at 96dpi without surprises.
    --}}
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            color: #111827;
            padding: 32px;
        }
        .day-block {
            margin-bottom: 20px;
            page-break-inside: avoid;
        }
        .day-label {
            font-size: 13px;
            font-weight: bold;
            color: #374151;
            background: #f3f4f6;
            padding: 6px 10px;
            border-radius: 4px;
            margin-bottom: 8px;
        }
        .no-appts {
            font-size: 11px;
            color: #9ca3af;
            padding: 4px 10px;
            font-style: italic;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            text-align: left;
            font-size: 10px;
            font-weight: bold;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 4px 8px;
            border-bottom: 1px solid #e5e7eb;
        }
        td {
            padding: 7px 8px;
            border-bottom: 1px solid #f3f4f6;
            font-size: 12px;
            vertical-align: top;
        }
        tr:last-child td { border-bottom: none; }
        .status-scheduled  { color: #1e40af; }
        .status-completed  { color: #374151; }
        .status-cancelled  { color: #9ca3af; text-decoration: line-through; }
        .status-missed     { color: #991b1b; }
        .footer {
            margin-top: 32px;
            padding-top: 12px;
            border-top: 1px solid #e5e7eb;
            font-size: 10px;
            color: #9ca3af;
            text-align: center;
        }
    </style>
</head>
<body>

    @php
        // Defensive defaults: callers that don't pre-build a $header array
        // (e.g. direct view renders in tests) get a sensible fallback derived
        // from $therapistName + $weekLabel instead of an "undefined variable"
        // error inside the shared partial.
        $header = $header ?? [
            'therapistName' => $therapistName ?? '—',
            'subtitle'      => $weekLabel ?? '',
            'logoDataUri'   => '',
        ];
    @endphp

    @include('filament.physio.appointments.partials.pdf-header')

    <div style="font-size:14px;font-weight:bold;color:#1a7abf;margin-bottom:14px;">
        Weekly Schedule
    </div>

    @foreach($days as $day)
        <div class="day-block">
            <div class="day-label">{{ $day['label'] }}</div>

            @if(count($day['appointments']) === 0)
                <div class="no-appts">No appointments scheduled</div>
            @else
                <table>
                    <thead>
                        <tr>
                            <th style="width:60px;">Time</th>
                            <th style="width:40px;">Dur.</th>
                            <th>Patient</th>
                            <th style="width:90px;">Type</th>
                            <th style="width:70px;">Status</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($day['appointments'] as $appt)
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($appt->time)->format('g:i A') }}</td>
                                <td>{{ (int) $appt->duration }}m</td>
                                <td>
                                    <strong>
                                        {{ $appt->patient?->user?->first_name }}
                                        {{ $appt->patient?->user?->last_name }}
                                    </strong>
                                    @if($appt->injury)
                                        <br>
                                        <span style="font-size:10px;color:#6b7280;">
                                            {{ $appt->injury->title }}
                                        </span>
                                    @endif
                                </td>
                                <td>{{ $appt->type->label() }}</td>
                                <td class="status-{{ $appt->status->value }}">
                                    {{ $appt->status->label() }}
                                </td>
                                <td style="color:#6b7280;font-size:11px;">
                                    {{ blank($appt->notes) ? '—' : $appt->notes }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach

    <div class="footer">
        Generated by TheraLink &nbsp;·&nbsp; {{ now()->format('M d, Y \a\t g:i A') }}
    </div>

</body>
</html>
