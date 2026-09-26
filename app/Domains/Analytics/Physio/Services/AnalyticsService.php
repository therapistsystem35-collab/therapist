<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Services;

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Str;

class AnalyticsService
{
    public function __construct(
        private readonly AnalyticsRepository $repository,
    ) {}

    public function getStatCards(AnalyticsFilterData $filter): array
    {
        $current = $this->repository->getStatCards(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        [$prevFrom, $prevTo] = $this->previousPeriod($filter->from, $filter->to);

        $previous = $this->repository->getPreviousPeriodStats(
            $filter->therapistId,
            $prevFrom,
            $prevTo,
        );

        $sessionsTrend = $this->countTrendDelta($current['sessions_completed'], $previous['sessions_completed']);
        $activePatientsTrend = $this->countTrendDelta($current['active_patients'], $previous['active_patients']);
        $newTrend = $this->countTrendDelta($current['new_patients'], $previous['new_patients']);
        $sessionsInPeriodTrend = $this->countTrendDelta($current['sessions_in_period'], $previous['sessions_in_period']);

        return [
            'sessions_completed' => $current['sessions_completed'],
            'sessions_completed_trend' => $sessionsTrend['label'],
            'sessions_completed_trend_up' => $sessionsTrend['positive'],
            'active_patients' => $current['active_patients'],
            'active_patients_trend' => $activePatientsTrend['label'],
            'active_patients_trend_up' => $activePatientsTrend['positive'],
            'new_patients' => $current['new_patients'],
            'new_patients_trend' => $newTrend['label'],
            'new_patients_trend_up' => $newTrend['positive'],
            'sessions_in_period' => $current['sessions_in_period'],
            'sessions_in_period_trend' => $sessionsInPeriodTrend['label'],
            'sessions_in_period_trend_up' => $sessionsInPeriodTrend['positive'],
            // Backward-compatible aliases for anything still reading the old keys.
            'sessions_this_week' => $current['sessions_in_period'],
            'sessions_this_week_trend' => $sessionsInPeriodTrend['label'],
            'sessions_this_week_trend_up' => $sessionsInPeriodTrend['positive'],
        ];
    }

    public function getSessionsOverTime(AnalyticsFilterData $filter): array
    {
        $from = $filter->from->copy()->startOfDay();
        $to = $filter->to->copy()->startOfDay();
        $groupByDay = $from->diffInDays($to) + 1 <= 31;

        $rows = $this->repository->getSessionsOverTime(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $hasData = collect($rows)->contains(
            static fn (array $row): bool => ($row['completed'] + $row['cancelled'] + $row['noshow']) > 0,
        );

        if (! $hasData) {
            return [
                'has_data' => false,
                'labels' => [],
                'completed' => [],
                'cancelled' => [],
                'noshow' => [],
            ];
        }

        $indexed = collect($rows)->keyBy('month_key');
        $labels = [];
        $completed = [];
        $cancelled = [];
        $noshow = [];

        if ($groupByDay) {
            $current = $from->copy();
            while ($current->lte($to)) {
                $periodKey = $current->format('Y-m-d');
                $row = $indexed->get($periodKey);
                $labels[] = $current->format('M d');
                $completed[] = (int) ($row['completed'] ?? 0);
                $cancelled[] = (int) ($row['cancelled'] ?? 0);
                $noshow[] = (int) ($row['noshow'] ?? 0);
                $current->addDay();
            }
        } else {
            $current = $from->copy()->startOfMonth();
            $end = $to->copy()->startOfMonth();
            while ($current->lte($end)) {
                $periodKey = $current->format('Y-m');
                $row = $indexed->get($periodKey);
                $labels[] = $current->format('M Y');
                $completed[] = (int) ($row['completed'] ?? 0);
                $cancelled[] = (int) ($row['cancelled'] ?? 0);
                $noshow[] = (int) ($row['noshow'] ?? 0);
                $current->addMonth();
            }
        }

        return [
            'has_data' => true,
            'labels' => $labels,
            'completed' => $completed,
            'cancelled' => $cancelled,
            'noshow' => $noshow,
        ];
    }

    public function getBookedVsCompleted(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getBookedVsCompleted(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $hasData = array_sum($result['booked']) + array_sum($result['completed']) > 0;

        $trimmed = $this->trimPeriodSeries($result['labels'], [
            'booked' => $result['booked'],
            'completed' => $result['completed'],
        ]);

        return [
            'has_data' => $hasData,
            'labels' => $trimmed['labels'],
            'booked' => $trimmed['datasets']['booked'],
            'completed' => $trimmed['datasets']['completed'],
            'sparse' => $trimmed['sparse'],
        ];
    }

    /**
     * "Reminders sent" stat card: reminders for appointments dated in the
     * period, with the same equal-length previous-period delta as the other
     * stat cards.
     *
     * @return array{count: int, trend: string, trend_up: bool}
     */
    public function getRemindersSentStat(AnalyticsFilterData $filter): array
    {
        $current = array_sum($this->repository->getRemindersSent($filter->therapistId, $filter->from, $filter->to)['sent']);

        [$prevFrom, $prevTo] = $this->previousPeriod($filter->from, $filter->to);
        $previous = array_sum($this->repository->getRemindersSent($filter->therapistId, $prevFrom, $prevTo)['sent']);

        $trend = $this->countTrendDelta($current, $previous);

        return [
            'count' => $current,
            'trend' => $trend['label'],
            'trend_up' => $trend['positive'],
        ];
    }

    /**
     * Reminder volume chart, bucketed and trimmed exactly like booked vs completed.
     *
     * @return array{has_data: bool, labels: list<string>, sent: list<int>, sparse: bool}
     */
    public function getRemindersSentSeries(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getRemindersSent($filter->therapistId, $filter->from, $filter->to);

        $trimmed = $this->trimPeriodSeries($result['labels'], ['sent' => $result['sent']]);

        return [
            'has_data' => array_sum($result['sent']) > 0,
            'labels' => $trimmed['labels'],
            'sent' => $trimmed['datasets']['sent'],
            'sparse' => $trimmed['sparse'],
        ];
    }

    public function getAppointmentStatusBreakdown(AnalyticsFilterData $filter): array
    {
        $counts = $this->repository->getAppointmentStatusBreakdown(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $total = array_sum($counts);

        $percentages = $total > 0
            ? array_map(
                static fn (int $count): int => (int) round(($count / $total) * 100),
                $counts,
            )
            : array_fill_keys(array_keys($counts), 0);

        return [
            'has_data' => $total > 0,
            'counts' => $counts,
            'percentages' => $percentages,
            'donut_data' => [
                $percentages['completed'],
                $percentages['noshow'],
                $percentages['cancelled'],
                $percentages['scheduled'],
            ],
            'legend' => [
                ['label' => 'Completed', 'pct' => $percentages['completed'], 'color' => '#2db89a'],
                ['label' => 'No-show', 'pct' => $percentages['noshow'], 'color' => '#e24b4a'],
                ['label' => 'Cancelled', 'pct' => $percentages['cancelled'], 'color' => '#d1d5db'],
                ['label' => 'Scheduled', 'pct' => $percentages['scheduled'], 'color' => '#378add'],
            ],
        ];
    }

    public function getCasesOpenedVsClosed(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getCasesOpenedVsClosed(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $trimmed = $this->trimPeriodSeries($result['labels'], [
            'opened' => $result['opened'],
            'closed' => $result['closed'],
        ]);

        $hasData = array_sum($trimmed['datasets']['opened']) + array_sum($trimmed['datasets']['closed']) > 0;

        return [
            'has_data' => $hasData,
            'labels' => $trimmed['labels'],
            'opened' => $trimmed['datasets']['opened'],
            'closed' => $trimmed['datasets']['closed'],
            'sparse' => $trimmed['sparse'],
        ];
    }

    public function getPeakHours(AnalyticsFilterData $filter): array
    {
        $rows = collect($this->repository->getPeakHours(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        ))->keyBy('hour');

        $labels = [];
        $counts = [];

        for ($hour = 8; $hour <= 17; $hour++) {
            $labels[] = $this->formatHourLabel($hour);
            $counts[] = (int) ($rows->get($hour)['count'] ?? 0);
        }

        $hasData = array_sum($counts) > 0;

        return [
            'has_data' => $hasData,
            'labels' => $labels,
            'counts' => $counts,
            ...$this->uniquePeakMeta($counts),
        ];
    }

    public function getBodyAreas(AnalyticsFilterData $filter): array
    {
        $rows = $this->repository->getBodyAreas(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        if ($rows === []) {
            return [
                'has_data' => false,
                'labels' => [],
                'counts' => [],
            ];
        }

        return [
            'has_data' => true,
            'labels' => array_column($rows, 'body_area'),
            'counts' => array_column($rows, 'count'),
        ];
    }

    public function getCaseSeverity(AnalyticsFilterData $filter): array
    {
        $rows = $this->repository->getCaseSeverity(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $normalized = [];
        $colors = [
            'mild' => '#2db89a',
            'moderate' => '#f59e0b',
            'severe' => '#e24b4a',
        ];

        foreach ($rows as $row) {
            $key = strtolower((string) $row['severity']);
            $normalized[$key] = ($normalized[$key] ?? 0) + (int) $row['count'];
        }

        $order = ['mild', 'moderate', 'severe'];
        $labels = [];
        $counts = [];

        foreach ($order as $severity) {
            if (! isset($normalized[$severity])) {
                continue;
            }
            $labels[] = ucfirst($severity);
            $counts[] = $normalized[$severity];
        }

        $total = array_sum($counts);

        if ($total === 0) {
            return [
                'has_data' => false,
                'labels' => [],
                'counts' => [],
                'percentages' => [],
                'donut_data' => [],
                'legend' => [],
            ];
        }

        $percentages = array_map(
            static fn (int $c): int => (int) round(($c / $total) * 100),
            $counts,
        );

        $legend = [];
        foreach ($labels as $index => $label) {
            $legend[] = [
                'label' => $label,
                'pct' => $percentages[$index] ?? 0,
                'color' => $colors[strtolower($label)] ?? '#9ca3af',
            ];
        }

        return [
            'has_data' => true,
            'labels' => $labels,
            'counts' => $counts,
            'percentages' => $percentages,
            'donut_data' => $percentages,
            'legend' => $legend,
        ];
    }

    public function getAvgSessionsPerCase(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getAvgSessionsPerCase(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $indexed = collect($result['monthly'])->keyBy('month_key');
        $labels = [];
        $values = [];

        $hasSparklineData = collect($result['monthly'])->contains(
            static fn (array $row): bool => ($row['avg'] ?? 0) > 0,
        );

        if ($hasSparklineData) {
            foreach ($this->monthKeysInRange($filter->from, $filter->to) as $monthKey => $label) {
                $row = $indexed->get($monthKey);
                $labels[] = $label;
                $values[] = (float) ($row['avg'] ?? 0);
            }
        }

        return [
            'average' => $result['average'],
            'average_display' => number_format((float) $result['average'], 1),
            'has_sparkline_data' => $hasSparklineData,
            'labels' => $labels,
            'values' => $values,
        ];
    }

    public function getCaseCompletionRate(AnalyticsFilterData $filter): array
    {
        $data = $this->repository->getCaseCompletionRate(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $closed = $data['closed_this_period'];
        $caseloadInPeriod = $data['caseload_in_period'];
        $previousClosed = $data['previous_closed'];

        $rate = $caseloadInPeriod > 0
            ? round(($closed / $caseloadInPeriod) * 100, 1)
            : 0.0;

        $trend = $closed - $previousClosed;
        $trendLabel = ($trend > 0 ? '+' : '').$trend;
        $trendComparisonLabel = $this->previousPeriodComparisonLabel($filter->from, $filter->to);
        $trendDisplay = $trend === 0
            ? '0 vs '.$trendComparisonLabel
            : $trendLabel.' vs '.$trendComparisonLabel;

        $from = $filter->from->copy()->startOfDay();
        $to = $filter->to->copy()->startOfDay();
        $periodRange = $from->isSameDay($to)
            ? $from->format('M j, Y')
            : $from->format('M j').' – '.$to->format('M j, Y');

        return [
            'closed_this_period' => $closed,
            'total_active' => $data['total_active'],
            'caseload_in_period' => $caseloadInPeriod,
            'previous_closed' => $previousClosed,
            'rate' => $rate,
            'rate_display' => number_format($rate, 1).'% completion rate',
            'period_range' => $periodRange,
            'trend' => $trend,
            'trend_label' => $trendLabel,
            'trend_comparison_label' => $trendComparisonLabel,
            'trend_display' => $trendDisplay,
            'trend_positive' => $trend > 0,
            'trend_negative' => $trend < 0,
            'trend_neutral' => $trend === 0,
        ];
    }

    public function getBusiestDays(AnalyticsFilterData $filter): array
    {
        $rows = collect($this->repository->getBusiestDays(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        ))->keyBy('dow');

        $dayMap = [
            1 => 'Mon',
            2 => 'Tue',
            3 => 'Wed',
            4 => 'Thu',
            5 => 'Fri',
            6 => 'Sat',
            0 => 'Sun',
        ];

        $labels = [];
        $counts = [];

        foreach ($dayMap as $dow => $label) {
            $labels[] = $label;
            $counts[] = (int) ($rows->get($dow)['count'] ?? 0);
        }

        $hasData = array_sum($counts) > 0;

        return [
            'has_data' => $hasData,
            'labels' => $labels,
            'counts' => $counts,
            ...$this->uniquePeakMeta($counts),
        ];
    }

    public function getInactivePatients(AnalyticsFilterData $filter): array
    {
        $payload = $this->repository->getInactivePatients($filter->therapistId);
        $patients = collect($payload['patients'] ?? [])
            ->map(static fn (array $patient): array => [
                ...$patient,
                'full_name' => Str::title($patient['full_name']),
            ])
            ->all();

        $flaggedCount = (int) ($payload['flagged_count'] ?? count($patients));

        return [
            'patients' => $patients,
            'flagged_count' => $flaggedCount,
            'truncated' => count($patients) < $flaggedCount,
            'list_limit' => AnalyticsRepository::UI_INACTIVE_LIST_LIMIT,
        ];
    }

    /**
     * Full inactive list for multi-sheet analytics exports (not the Analysis UI cap).
     *
     * @return array{patients: list<array<string, mixed>>, flagged_count: int, truncated: bool}
     */
    public function getInactivePatientsForExport(AnalyticsFilterData $filter): array
    {
        $patients = collect($this->repository->getInactivePatientsForExport($filter->therapistId))
            ->map(static fn (array $patient): array => [
                ...$patient,
                'full_name' => Str::title($patient['full_name']),
            ])
            ->all();

        return [
            'patients' => $patients,
            'flagged_count' => count($patients),
            'truncated' => false,
        ];
    }

    public function getKeyInsight(AnalyticsFilterData $filter): array
    {
        $busiest = $this->getBusiestDays($filter);
        $inactive = $this->getInactivePatients($filter);

        $current = $this->repository->getStatCards(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        [$prevFrom, $prevTo] = $this->previousPeriod($filter->from, $filter->to);
        $previous = $this->repository->getPreviousPeriodStats(
            $filter->therapistId,
            $prevFrom,
            $prevTo,
        );

        $sessionsDelta = $current['sessions_completed'] - $previous['sessions_completed'];
        $inactiveCount = (int) $inactive['flagged_count'];
        $sentences = [];

        if (($busiest['peak_index'] ?? -1) >= 0) {
            $busiestDay = $this->expandWeekdayLabel($busiest['labels'][$busiest['peak_index']] ?? '');
            if ($busiestDay !== '') {
                $sentences[] = "{$busiestDay} is your busiest day.";
            }
        }

        if ($sessionsDelta > 0) {
            $sentences[] = 'Completed sessions are up '.$sessionsDelta.' vs the previous period.';
        } elseif ($sessionsDelta < 0) {
            $sentences[] = 'Completed sessions are down '.abs($sessionsDelta).' vs the previous period.';
        } else {
            $sentences[] = 'Completed sessions are unchanged vs the previous period.';
        }

        if ($inactiveCount > 0) {
            $verb = $inactiveCount === 1 ? "hasn't" : "haven't";
            $word = $inactiveCount === 1 ? 'patient' : 'patients';
            $sentences[] = "{$inactiveCount} {$word} with open cases {$verb} visited in over 30 days.";
        }

        return [
            'message' => implode(' ', $sentences),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function previousPeriod(Carbon $from, Carbon $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $prevTo = $from->copy()->subDay()->endOfDay();
        $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();

        return [$prevFrom, $prevTo];
    }

    /**
     * Human label for the equal-length window immediately before the selected range.
     */
    private function previousPeriodComparisonLabel(Carbon $from, Carbon $to): string
    {
        $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

        return match (true) {
            $days <= 8 => 'last week',
            $days <= 32 => 'last month',
            $days <= 370 => 'last year',
            default => 'previous period',
        };
    }

    /**
     * @param  list<string>  $labels
     * @param  array<string, list<int>>  $datasets
     * @return array{
     *     labels: list<string>,
     *     datasets: array<string, list<int>>,
     *     sparse: bool,
     * }
     */
    private function trimPeriodSeries(array $labels, array $datasets): array
    {
        if ($labels === []) {
            return [
                'labels' => [],
                'datasets' => array_map(static fn (array $dataset): array => [], $datasets),
                'sparse' => true,
            ];
        }

        $lastNonZero = 0;
        foreach ($labels as $i => $label) {
            foreach ($datasets as $dataset) {
                if (($dataset[$i] ?? 0) > 0) {
                    $lastNonZero = $i;

                    break;
                }
            }
        }

        $trimTo = min($lastNonZero + 1, count($labels) - 1);
        $trimmedLabels = array_slice($labels, 0, $trimTo + 1);
        $trimmedDatasets = [];

        foreach ($datasets as $key => $dataset) {
            $trimmedDatasets[$key] = array_slice($dataset, 0, $trimTo + 1);
        }

        return [
            'labels' => $trimmedLabels,
            'datasets' => $trimmedDatasets,
            'sparse' => count($trimmedLabels) < 4,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function monthKeysInRange(Carbon $from, Carbon $to): array
    {
        $months = [];
        $period = CarbonPeriod::create(
            $from->copy()->startOfMonth(),
            '1 month',
            $to->copy()->startOfMonth(),
        );

        foreach ($period as $month) {
            $months[$month->format('Y-m')] = $month->format('M');
        }

        return $months;
    }

    private function formatHourLabel(int $hour): string
    {
        if ($hour === 12) {
            return '12pm';
        }

        if ($hour < 12) {
            return $hour.'am';
        }

        return ($hour - 12).'pm';
    }

    /**
     * @param  list<int>  $counts
     * @return array{peak_index: int, peak_value: int}
     */
    private function uniquePeakMeta(array $counts): array
    {
        if ($counts === []) {
            return ['peak_index' => -1, 'peak_value' => 0];
        }

        $peakValue = max($counts);
        $maxCount = count(array_filter($counts, static fn (int $v): bool => $v === $peakValue));

        if ($peakValue <= 0 || $maxCount !== 1) {
            return ['peak_index' => -1, 'peak_value' => $peakValue];
        }

        return [
            'peak_index' => (int) array_search($peakValue, $counts, true),
            'peak_value' => $peakValue,
        ];
    }

    private function expandWeekdayLabel(string $label): string
    {
        return match ($label) {
            'Mon' => 'Monday',
            'Tue' => 'Tuesday',
            'Wed' => 'Wednesday',
            'Thu' => 'Thursday',
            'Fri' => 'Friday',
            'Sat' => 'Saturday',
            'Sun' => 'Sunday',
            default => '',
        };
    }

    /**
     * @return array{label: string, positive: bool}
     */
    private function countTrendDelta(int $current, int $previous): array
    {
        $delta = $current - $previous;
        $sign = $delta > 0 ? '+' : '';

        return [
            'label' => $delta === 0 ? '0' : $sign.$delta,
            'positive' => $delta >= 0,
        ];
    }
}
