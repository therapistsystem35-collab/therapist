<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Support;

/**
 * The analytics export data (ExportPhysioAnalyticsPdfAction::buildExportData) as props for
 * resources/js/print/AnalyticsReport.tsx. A metric the plan does not grant stays null. Counts are
 * ints; rates and medians keep the text the report has always printed for them.
 */
final class AnalyticsReportPrintProps
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function from(array $data): array
    {
        $stats = $data['statCards'];
        $pain = $data['clinicalPainChange'];
        $completion = $data['caseCompletionRate'];
        $reminderStat = $data['remindersSentStat'];
        $reminders = $data['remindersSent'];
        $noShow = $data['noShowBySlot'];
        $lead = $data['bookingLeadTime'];

        return [
            'stats' => $stats === null ? null : [
                'sessionsCompleted' => (int) ($stats['sessions_completed'] ?? 0),
                'activePatients' => (int) ($stats['active_patients'] ?? 0),
                'newPatients' => (int) ($stats['new_patients'] ?? 0),
                'appointmentsHeld' => (int) ($stats['sessions_in_period'] ?? 0),
            ],
            'appointmentsByStatus' => self::series($data['appointmentsByStatus'], ['completed', 'missed', 'cancelled']),
            'painChange' => $pain === null ? null : [
                'hasData' => ($pain['has_data'] ?? false) === true,
                'relief' => ($pain['relief'] ?? null) !== null ? number_format((float) $pain['relief'], 1) : null,
                'reliefSessions' => (int) ($pain['relief_sessions'] ?? 0),
                'minSessions' => (int) ($pain['min_sessions'] ?? 0),
                'lasting' => ($pain['lasting'] ?? null) !== null ? number_format((float) $pain['lasting'], 1) : null,
                'lastingCases' => (int) ($pain['lasting_cases'] ?? 0),
                'minCases' => (int) ($pain['min_cases'] ?? 0),
                'reading' => filled($pain['reading'] ?? null) ? (string) $pain['reading'] : null,
            ],
            'casesOpenedVsClosed' => $data['casesOpenedVsClosed'] === null ? null : self::series($data['casesOpenedVsClosed'], ['opened', 'closed']),
            'completion' => $completion === null ? null : [
                'closed' => (int) ($completion['closed_this_period'] ?? 0),
                'caseload' => (int) ($completion['caseload_in_period'] ?? 0),
                'rate' => number_format((float) ($completion['rate'] ?? 0), 1),
                'trend' => (string) ($completion['trend_display'] ?? ''),
            ],
            'reminders' => $reminderStat === null || $reminders === null ? null : [
                'count' => (int) ($reminderStat['count'] ?? 0),
                'trend' => (string) ($reminderStat['trend'] ?? '0'),
                'rows' => self::series($reminders, ['sent']),
            ],
            'busiestDays' => $data['busiestDays'] === null ? null : self::series($data['busiestDays'], ['counts' => 'count']),
            'peakHours' => $data['peakHours'] === null ? null : self::series($data['peakHours'], ['counts' => 'count']),
            'noShow' => $noShow === null ? null : [
                'overallRate' => self::text($noShow['overall_rate'] ?? null),
                'missed' => (int) ($noShow['missed'] ?? 0),
                'rated' => (int) ($noShow['rated'] ?? 0),
                'minSample' => (int) ($noShow['min_sample'] ?? 0),
                'hasData' => ($noShow['has_data'] ?? false) === true,
                'hours' => array_map(static fn (array $hour): string => (string) $hour['label'], $noShow['hours'] ?? []),
                'rows' => array_map(static fn (array $row): array => [
                    'day' => (string) $row['day'],
                    'cells' => array_map(static fn (array $cell): array => [
                        'rate' => self::text($cell['rate'] ?? null),
                        'missed' => (int) ($cell['missed'] ?? 0),
                        'rated' => (int) ($cell['rated'] ?? 0),
                    ], $row['cells'] ?? []),
                    'rate' => self::text($row['rate'] ?? null),
                    'rated' => (int) ($row['rated'] ?? 0),
                ], $noShow['rows'] ?? []),
            ],
            'leadTime' => $lead === null ? null : [
                'medianDays' => ($lead['median_days'] ?? null) !== null ? (int) $lead['median_days'] : null,
                'sameDayShare' => (string) ($lead['same_day_share'] ?? 0),
                'total' => (int) ($lead['total'] ?? 0),
                'backdated' => (int) ($lead['backdated'] ?? 0),
                'rows' => self::series($lead, ['counts' => 'count']),
            ],
            'unbooked' => $data['unbookedPatients'] === null ? null : array_map(static fn (array $patient): array => [
                'name' => (string) ($patient['full_name'] ?? ''),
                'fileNo' => self::text($patient['file_no'] ?? null),
                'lastActivity' => self::text($patient['last_session_date'] ?? null),
                'daysInactive' => (int) ($patient['days_inactive'] ?? 0),
                'openCases' => (int) ($patient['open_cases_count'] ?? 0),
            ], array_values($data['unbookedPatients']['patients'] ?? [])),
            'exerciseUsage' => $data['exerciseUsage'] === null ? null : array_map(static fn (array $row): array => [
                'name' => (string) $row['name'],
                'timesPrescribed' => (int) $row['times_prescribed'],
                'patients' => (int) $row['patients'],
            ], array_values($data['exerciseUsage']['rows'] ?? [])),
            'bodyAreas' => $data['bodyAreas'] === null ? null : array_map(static fn (array $row): array => [
                'bodyArea' => (string) $row['body_area'],
                'count' => (int) $row['count'],
            ], array_values($data['bodyAreas']['rows'] ?? [])),
        ];
    }

    /**
     * A chart series ({labels, key: []}) as rows ({label, key}); `['counts' => 'count']` renames a column.
     *
     * @param  array<string, mixed>  $series
     * @param  array<int|string, string>  $columns
     * @return list<array<string, int|string>>
     */
    private static function series(array $series, array $columns): array
    {
        $rows = [];

        foreach (array_values($series['labels'] ?? []) as $index => $label) {
            $row = ['label' => (string) $label];

            foreach ($columns as $from => $to) {
                $source = is_int($from) ? $to : $from;
                $row[$to] = (int) (array_values($series[$source] ?? [])[$index] ?? 0);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
