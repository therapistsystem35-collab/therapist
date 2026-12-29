<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Services;

use App\Core\Analytics\Support\HalfHourPeakHours;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;

class AnalyticsService
{
    /**
     * Smallest completed-or-missed denominator that earns a published no-show
     * percentage. Below it the raw counts are shown instead.
     */
    public const int NO_SHOW_MIN_SAMPLE = 10;

    /**
     * Pain metrics follow the same rule as the no-show rate: below the
     * threshold the counts are shown and no figure is published. Each figure
     * has its own denominator, so each has its own threshold — scored sessions
     * for relief within a session, cases for change across a case.
     */
    public const int PAIN_MIN_SESSIONS = 10;

    public const int PAIN_MIN_CASES = 5;

    /**
     * Points on the 0–10 scale by which change across a case must exceed
     * relief within a session before the card says relief appears to carry
     * over. A display threshold for choosing a sentence, not a clinical one.
     */
    public const float PAIN_CARRY_OVER_POINTS = 1.0;

    public function __construct(
        private readonly AnalyticsRepository $repository,
    ) {}

    /**
     * Analysis first-paint bag: one Redis pack for period metrics + unbooked list.
     * Callers gate individual keys by plan; omitted metrics stay computed in the
     * pack so a plan upgrade within TTL does not need a second cold fill.
     *
     * @return array{
     *     statCards: array<string, mixed>,
     *     caseCompletionRate: array<string, mixed>,
     *     clinicalPainChange: array<string, mixed>,
     *     unbookedPatients: array<string, mixed>,
     *     remindersSent: array<string, mixed>,
     *     exerciseUsage: array<string, mixed>,
     *     bodyAreas: array<string, mixed>,
     *     keyInsight: array{message: string},
     * }
     */
    public function getFirstPaintDashboard(AnalyticsFilterData $filter): array
    {
        $pack = $this->repository->getDashboardSummaryPack(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        );

        $statCards = $this->presentStatCards($pack['stat_cards'], $pack['stat_cards_previous']);
        $unbookedPatients = $this->getUnbookedPatients($filter);
        $busiest = $this->presentBusiestDays($pack['busiest_days']);

        return [
            'statCards' => $statCards,
            'caseCompletionRate' => $this->presentCaseCompletionRate($filter, $pack['case_completion_rate']),
            'clinicalPainChange' => $this->presentClinicalPainChange($pack['pain_change']),
            'unbookedPatients' => $unbookedPatients,
            'remindersSent' => $this->presentRemindersSentStat(
                $pack['reminders_sent'],
                $pack['reminders_sent_previous'],
            ),
            'exerciseUsage' => $this->presentExerciseUsage($pack['exercise_usage']),
            'bodyAreas' => $this->presentBodyAreas($pack['body_areas']),
            'keyInsight' => $this->presentKeyInsight(
                $filter,
                $busiest,
                $unbookedPatients,
                $pack['stat_cards'],
                $pack['stat_cards_previous'],
            ),
        ];
    }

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

        return $this->presentStatCards($current, $previous);
    }

    /**
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return array<string, mixed>
     */
    private function presentStatCards(array $current, array $previous): array
    {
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
        ];
    }

    /**
     * "Reminders sent" stat card: reminders sent during the
     * period, with the same equal-length previous-period delta as the other
     * stat cards.
     *
     * @return array{count: int, trend: string, trend_up: bool}
     */
    public function getRemindersSentStat(AnalyticsFilterData $filter): array
    {
        $current = $this->repository->getRemindersSent($filter->therapistId, $filter->from, $filter->to);

        [$prevFrom, $prevTo] = $this->previousPeriod($filter->from, $filter->to);
        $previous = $this->repository->getRemindersSent($filter->therapistId, $prevFrom, $prevTo);

        return $this->presentRemindersSentStat($current, $previous);
    }

    /**
     * @param  array{labels: list<string>, sent: list<int>}  $current
     * @param  array{labels: list<string>, sent: list<int>}  $previous
     * @return array{count: int, trend: string, trend_up: bool}
     */
    private function presentRemindersSentStat(array $current, array $previous): array
    {
        $currentCount = array_sum($current['sent']);
        $previousCount = array_sum($previous['sent']);
        $trend = $this->countTrendDelta($currentCount, $previousCount);

        return [
            'count' => $currentCount,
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

    /**
     * One chart for appointment volume and outcome: per bucket, appointments
     * dated in the period split by status. Replaces the former "booked vs
     * completed" line and the separate status donut.
     *
     * @return array{
     *     has_data: bool,
     *     labels: list<string>,
     *     completed: list<int>,
     *     missed: list<int>,
     *     cancelled: list<int>,
     *     totals: array{completed: int, missed: int, cancelled: int, total: int},
     *     sparse: bool,
     * }
     */
    public function getAppointmentsByStatus(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getAppointmentsByStatus($filter->therapistId, $filter->from, $filter->to);
        $keys = ['completed', 'missed', 'cancelled'];

        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = array_sum($result[$key]);
        }
        $totals['total'] = array_sum($totals);

        $trimmed = $this->trimPeriodSeries(
            $result['labels'],
            array_intersect_key($result, array_flip($keys)),
        );

        return [
            'has_data' => $totals['total'] > 0,
            'labels' => $trimmed['labels'],
            ...$trimmed['datasets'],
            'totals' => $totals,
            'sparse' => $trimmed['sparse'],
        ];
    }

    /**
     * No-show rate by weekday (rows, Monday first) and start hour (columns).
     *
     * rate = missed ÷ (missed + attended), where attended means any completed
     * appointment, including appointments closed automatically at end time.
     * Hours span the earliest to latest hour with data.
     *
     * A rate is only reported once the denominator reaches
     * {@see NO_SHOW_MIN_SAMPLE}, at every level: overall, per weekday row and
     * per weekday/hour cell. Below it the counts stand on their own and the
     * caller says so — one missed appointment out of one is not a 100%
     * no-show rate.
     *
     * @return array{
     *     has_data: bool,
     *     hours: list<array{hour: int, label: string}>,
     *     rows: list<array{day: string, cells: list<array{rate: int|null, intensity_rate: int|null, missed: int, attended: int, rated: int, sparse: bool, level: int}>, rate: int|null, rated: int, sparse: bool}>,
     *     overall_rate: int|null,
     *     rated: int,
     *     sparse: bool,
     *     min_sample: int,
     *     missed: int,
     *     attended: int,
     * }
     */
    public function getNoShowBySlot(AnalyticsFilterData $filter): array
    {
        $rows = $this->repository->getNoShowBySlot($filter->therapistId, $filter->from, $filter->to);

        $missed = array_sum(array_column($rows, 'missed'));
        $attended = array_sum(array_column($rows, 'attended'));

        $rated = array_values(array_filter($rows, static fn (array $row): bool => ($row['missed'] + $row['attended']) > 0));

        if ($rated === []) {
            return [
                'has_data' => false,
                'hours' => [],
                'rows' => [],
                'overall_rate' => null,
                'rated' => 0,
                'sparse' => false,
                'min_sample' => self::NO_SHOW_MIN_SAMPLE,
                'missed' => $missed,
                'attended' => $attended,
            ];
        }

        $hourValues = array_column($rated, 'hour');
        $hours = range(min($hourValues), max($hourValues));

        $index = [];
        foreach ($rated as $row) {
            $index[$row['dow']][$row['hour']] = $row;
        }

        $dayLabels = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $gridRows = [];

        foreach ($dayLabels as $dow => $label) {
            $cells = [];
            $dayMissed = 0;
            $dayAttended = 0;

            foreach ($hours as $hour) {
                $cellMissed = (int) ($index[$dow][$hour]['missed'] ?? 0);
                $cellAttended = (int) ($index[$dow][$hour]['attended'] ?? 0);
                $dayMissed += $cellMissed;
                $dayAttended += $cellAttended;
                $cellRated = $cellMissed + $cellAttended;
                $rate = $this->rateAboveMinSample($cellMissed, $cellRated);
                $intensityRate = $this->percentOrNull($cellMissed, $cellRated);

                $cells[] = [
                    'rate' => $rate,
                    'intensity_rate' => $intensityRate,
                    'missed' => $cellMissed,
                    'attended' => $cellAttended,
                    'rated' => $cellRated,
                    'sparse' => $cellRated > 0 && $cellRated < self::NO_SHOW_MIN_SAMPLE,
                    'level' => $this->noShowLevel($intensityRate),
                ];
            }

            $dayRated = $dayMissed + $dayAttended;

            $gridRows[] = [
                'day' => $label,
                'cells' => $cells,
                'rate' => $this->rateAboveMinSample($dayMissed, $dayRated),
                'rated' => $dayRated,
                'sparse' => $dayRated > 0 && $dayRated < self::NO_SHOW_MIN_SAMPLE,
            ];
        }

        $totalRated = $missed + $attended;

        return [
            'has_data' => true,
            'hours' => array_map(fn (int $hour): array => ['hour' => $hour, 'label' => $this->formatHourLabel($hour)], $hours),
            'rows' => $gridRows,
            'overall_rate' => $this->rateAboveMinSample($missed, $totalRated),
            'rated' => $totalRated,
            'sparse' => $totalRated < self::NO_SHOW_MIN_SAMPLE,
            'min_sample' => self::NO_SHOW_MIN_SAMPLE,
            'missed' => $missed,
            'attended' => $attended,
        ];
    }

    /**
     * Booking lead time distribution for appointments dated in the period.
     * Backdated rows (created after the appointment date) are excluded and
     * counted separately.
     *
     * @return array{
     *     has_data: bool,
     *     labels: list<string>,
     *     counts: list<int>,
     *     total: int,
     *     median_days: int|null,
     *     same_day_share: int|null,
     *     backdated: int,
     * }
     */
    public function getBookingLeadTime(AnalyticsFilterData $filter): array
    {
        $byDays = $this->repository->getBookingLeadTimes($filter->therapistId, $filter->from, $filter->to);

        $buckets = [
            ['label' => 'Same day', 'min' => 0, 'max' => 0],
            ['label' => '1 day', 'min' => 1, 'max' => 1],
            ['label' => '2–3 days', 'min' => 2, 'max' => 3],
            ['label' => '4–7 days', 'min' => 4, 'max' => 7],
            ['label' => '8–14 days', 'min' => 8, 'max' => 14],
            ['label' => '15–30 days', 'min' => 15, 'max' => 30],
            ['label' => '31+ days', 'min' => 31, 'max' => PHP_INT_MAX],
        ];

        $counts = array_fill(0, count($buckets), 0);
        $backdated = 0;
        $valid = [];

        foreach ($byDays as $days => $count) {
            if ($days < 0) {
                $backdated += $count;

                continue;
            }

            $valid[$days] = $count;

            foreach ($buckets as $i => $bucket) {
                if ($days >= $bucket['min'] && $days <= $bucket['max']) {
                    $counts[$i] += $count;

                    break;
                }
            }
        }

        $total = array_sum($counts);

        return [
            'has_data' => $total > 0,
            'labels' => array_column($buckets, 'label'),
            'counts' => $counts,
            'total' => $total,
            'median_days' => $this->medianFromCounts($valid),
            'same_day_share' => $this->percentOrNull($counts[0], $total),
            'backdated' => $backdated,
        ];
    }

    /**
     * Cached pending follow-ups for Dashboard + daily briefing.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function getPendingFollowUps(
        int $therapistId,
        int $limit = AnalyticsRepository::PENDING_FOLLOW_UPS_UI_LIMIT,
    ): SupportCollection {
        return collect($this->repository->getPendingFollowUps($therapistId, $limit))
            ->map(static function (array $row): PendingFollowUpData {
                $lastSession = filled($row['last_session_date'] ?? null)
                    ? CarbonImmutable::parse((string) $row['last_session_date'])->startOfDay()
                    : null;

                return new PendingFollowUpData(
                    patientId: (int) $row['patient_id'],
                    patientName: (string) $row['patient_name'],
                    patientInitials: (string) $row['patient_initials'],
                    caseId: (int) $row['case_id'],
                    caseTitle: (string) $row['case_title'],
                    caseStatus: (string) $row['case_status'],
                    lastSessionDate: $lastSession,
                    daysSinceLastSession: isset($row['days_since_last_session'])
                        ? (int) $row['days_since_last_session']
                        : null,
                );
            })
            ->values();
    }

    /**
     * "Mid-treatment, nothing booked" list for the Analysis page (capped).
     *
     * @return array{patients: list<array<string, mixed>>, flagged_count: int, truncated: bool, list_limit: int}
     */
    public function getUnbookedPatients(AnalyticsFilterData $filter): array
    {
        $payload = $this->repository->getUnbookedOpenCasePatients($filter->therapistId);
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
            'list_limit' => AnalyticsRepository::UI_PATIENT_LIST_LIMIT,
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

    /**
     * The 24-hour day in 48 half hours: sessions running at once on an average day of the
     * period (see HalfHourPeakHours). Days count the whole period, from and to inclusive.
     *
     * @return array<string, mixed>
     */
    public function getDayPeakHours(AnalyticsFilterData $filter): array
    {
        $days = (int) $filter->from->copy()->startOfDay()->diffInDays($filter->to->copy()->startOfDay(), true) + 1;
        $view = HalfHourPeakHours::build(
            $this->repository->getHalfHourMinutes($filter->therapistId, $filter->from, $filter->to),
            $days,
        );

        return ['has_data' => ! $view['empty'], ...$view];
    }

    /**
     * Morning appointment activity (8am–12pm): per-hour counts plus a running cumulative total
     * for the filtered period. Always available on the analysis page.
     *
     * @return array{
     *     has_data: bool,
     *     labels: list<string>,
     *     counts: list<int>,
     *     cumulative: list<int>,
     *     total: int,
     *     rate: float,
     *     peak_index: int,
     *     peak_value: int,
     *     peak_label: string|null
     * }
     */
    public function getMorningAppointmentActivity(AnalyticsFilterData $filter): array
    {
        $rows = collect($this->repository->getPeakHours(
            $filter->therapistId,
            $filter->from,
            $filter->to,
        ))->keyBy('hour');

        $labels = [];
        $counts = [];
        $cumulative = [];
        $running = 0;

        for ($hour = 8; $hour <= 12; $hour++) {
            $count = (int) ($rows->get($hour)['count'] ?? 0);
            $running += $count;
            $labels[] = $this->formatHourLabel($hour);
            $counts[] = $count;
            $cumulative[] = $running;
        }

        $total = $running;
        $meta = $this->uniquePeakMeta($counts);

        return [
            'has_data' => $total > 0,
            'labels' => $labels,
            'counts' => $counts,
            'cumulative' => $cumulative,
            'total' => $total,
            'rate' => round($total / max(count($counts), 1), 1),
            'peak_index' => $meta['peak_index'],
            'peak_value' => $meta['peak_value'],
            'peak_label' => $meta['peak_index'] >= 0 ? $labels[$meta['peak_index']] : null,
        ];
    }

    public function getCaseCompletionRate(AnalyticsFilterData $filter): array
    {
        return $this->presentCaseCompletionRate(
            $filter,
            $this->repository->getCaseCompletionRate(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
    }

    /**
     * @param  array{closed_this_period: int, caseload_in_period: int, previous_closed: int}  $data
     * @return array<string, mixed>
     */
    private function presentCaseCompletionRate(AnalyticsFilterData $filter, array $data): array
    {
        $closed = $data['closed_this_period'];
        $caseloadInPeriod = $data['caseload_in_period'];
        $previousClosed = $data['previous_closed'];

        $rate = $caseloadInPeriod > 0
            ? round(($closed / $caseloadInPeriod) * 100, 1)
            : 0.0;

        $trend = $closed - $previousClosed;
        $trendLabel = ($trend > 0 ? '+' : '').$trend;
        $trendComparisonLabel = ResolvesPeriodDateRange::comparisonLabel($filter->from, $filter->to);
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
        return $this->presentBusiestDays(
            $this->repository->getBusiestDays(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
    }

    /**
     * @param  list<array{dow: int, count: int}>  $rows
     * @return array{has_data: bool, labels: list<string>, counts: list<int>, peak_index?: int, ...}
     */
    private function presentBusiestDays(array $rows): array
    {
        $indexed = collect($rows)->keyBy('dow');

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
            $counts[] = (int) ($indexed->get($dow)['count'] ?? 0);
        }

        return [
            'has_data' => array_sum($counts) > 0,
            'labels' => $labels,
            'counts' => $counts,
            ...$this->uniquePeakMeta($counts),
        ];
    }

    /**
     * Full "mid-treatment, nothing booked" list for exports — the same
     * definition as {@see getUnbookedPatients()} without the UI cap.
     *
     * @return array{patients: list<array<string, mixed>>, flagged_count: int, truncated: bool}
     */
    public function getUnbookedPatientsForExport(AnalyticsFilterData $filter): array
    {
        $patients = collect($this->repository->getUnbookedOpenCasePatientsForExport($filter->therapistId))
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

    /**
     * "Exercise library usage": the exercises prescribed most often over
     * sessions dated in the period, as a share-of-top bar list rather than a
     * chart. `share` is relative to the busiest row, so the longest bar is
     * always full width.
     *
     * @return array{
     *     has_data: bool,
     *     rows: list<array{exercise_id: int, name: string, times_prescribed: int, patients: int, share: int}>,
     *     total_prescriptions: int,
     *     limit: int,
     * }
     */
    public function getExerciseUsage(AnalyticsFilterData $filter): array
    {
        return $this->presentExerciseUsage(
            $this->repository->getExerciseUsage(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
    }

    /**
     * @param  list<array{exercise_id: int, name: string, times_prescribed: int, patients: int}>  $rows
     * @return array<string, mixed>
     */
    private function presentExerciseUsage(array $rows): array
    {
        $peak = $rows === [] ? 0 : max(array_column($rows, 'times_prescribed'));

        return [
            'has_data' => $rows !== [],
            'rows' => array_map(
                static fn (array $row): array => [
                    ...$row,
                    'share' => $peak > 0 ? (int) round(($row['times_prescribed'] / $peak) * 100) : 0,
                ],
                $rows,
            ),
            'total_prescriptions' => array_sum(array_column($rows, 'times_prescribed')),
            'limit' => AnalyticsRepository::EXERCISE_USAGE_LIMIT,
        ];
    }

    /**
     * "Body areas treated": cases opened in the period grouped by body area.
     *
     * The column is free text, so the repository groups it case- and
     * whitespace-insensitively and this method title-cases the result for
     * display — "Knee" and "knee " are one bar labelled "Knee".
     *
     * @return array{
     *     has_data: bool,
     *     rows: list<array{body_area: string, count: int, share: int}>,
     *     total_cases: int,
     *     limit: int,
     * }
     */
    public function getBodyAreas(AnalyticsFilterData $filter): array
    {
        return $this->presentBodyAreas(
            $this->repository->getBodyAreas(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
    }

    /**
     * @param  list<array{body_area: string, count: int}>  $rows
     * @return array<string, mixed>
     */
    private function presentBodyAreas(array $rows): array
    {
        $peak = $rows === [] ? 0 : max(array_column($rows, 'count'));

        return [
            'has_data' => $rows !== [],
            'rows' => array_map(
                static fn (array $row): array => [
                    'body_area' => Str::title($row['body_area']),
                    'count' => $row['count'],
                    'share' => $peak > 0 ? (int) round(($row['count'] / $peak) * 100) : 0,
                ],
                $rows,
            ),
            'total_cases' => array_sum(array_column($rows, 'count')),
            'limit' => AnalyticsRepository::BODY_AREAS_LIMIT,
        ];
    }

    /**
     * The key-insight banner mixes two time bases: the busiest day and the
     * session delta belong to the selected period, the mid-treatment count is
     * as of today. Each clause now names its window, so the sentence can never
     * read as if the count were scoped to the period too.
     */
    public function getKeyInsight(AnalyticsFilterData $filter): array
    {
        $busiest = $this->getBusiestDays($filter);
        $unbooked = $this->getUnbookedPatients($filter);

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

        return $this->presentKeyInsight($filter, $busiest, $unbooked, $current, $previous);
    }

    /**
     * @param  array<string, mixed>  $busiest
     * @param  array<string, mixed>  $unbooked
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return array{message: string}
     */
    private function presentKeyInsight(
        AnalyticsFilterData $filter,
        array $busiest,
        array $unbooked,
        array $current,
        array $previous,
    ): array {
        $window = ResolvesPeriodDateRange::describe($filter->from, $filter->to);
        $comparison = ResolvesPeriodDateRange::comparisonLabel($filter->from, $filter->to);
        $sessionsDelta = $current['sessions_completed'] - $previous['sessions_completed'];
        $unbookedCount = (int) $unbooked['flagged_count'];

        $periodClauses = [];

        if (($busiest['peak_index'] ?? -1) >= 0) {
            $busiestDay = $this->expandWeekdayLabel($busiest['labels'][$busiest['peak_index']] ?? '');
            if ($busiestDay !== '') {
                $periodClauses[] = "{$busiestDay} is your busiest day";
            }
        }

        $periodClauses[] = match (true) {
            $sessionsDelta > 0 => 'completed sessions are up '.$sessionsDelta.' vs '.$comparison,
            $sessionsDelta < 0 => 'completed sessions are down '.abs($sessionsDelta).' vs '.$comparison,
            default => 'completed sessions are level with '.$comparison,
        };

        $sentences = [$window.': '.implode(', and ', $periodClauses).'.'];

        if ($unbookedCount > 0) {
            $word = $unbookedCount === 1 ? 'patient has' : 'patients have';
            $sentences[] = "As of today, {$unbookedCount} mid-treatment {$word} nothing booked.";
        }

        return [
            'message' => implode(' ', $sentences),
        ];
    }

    /**
     * "Pain relief vs lasting change" for the Clinical insights slot, on the
     * 0–10 pain scale recorded at the start and end of every session.
     *
     * - relief: mean (before − after) over scored sessions dated in the period
     * - lasting: median (first session's before − latest session's after) over
     *   cases with at least two scored sessions in the period
     *
     * Lasting change includes the latest session's own relief, so when the two
     * are close most of a case's drop is in-session relief that does not carry
     * over; when lasting clearly exceeds relief, the drop appears to hold
     * between visits. The card says "appears" on purpose: self-reported pain
     * does not show function, recovery or what caused a change.
     *
     * @return array{
     *     has_data: bool,
     *     relief: float|null,
     *     relief_sessions: int,
     *     relief_sparse: bool,
     *     lasting: float|null,
     *     lasting_cases: int,
     *     lasting_sparse: bool,
     *     min_sessions: int,
     *     min_cases: int,
     *     reading: string|null,
     * }
     */
    public function getClinicalPainChange(AnalyticsFilterData $filter): array
    {
        return $this->presentClinicalPainChange(
            $this->repository->getPainChange($filter->therapistId, $filter->from, $filter->to),
        );
    }

    /**
     * @param  array{scored_sessions: int, relief_sum: float, case_deltas: list<float|int|string>}  $data
     * @return array<string, mixed>
     */
    private function presentClinicalPainChange(array $data): array
    {
        $sessions = (int) $data['scored_sessions'];
        $reliefSum = (float) $data['relief_sum'];
        $caseDeltas = array_map('floatval', $data['case_deltas']);
        $cases = count($caseDeltas);

        $relief = $sessions >= self::PAIN_MIN_SESSIONS
            ? round($reliefSum / $sessions, 1)
            : null;
        $lasting = $cases >= self::PAIN_MIN_CASES
            ? round($this->medianOf($caseDeltas), 1)
            : null;

        $reading = null;
        if ($relief !== null && $lasting !== null) {
            $reading = $lasting - $relief >= self::PAIN_CARRY_OVER_POINTS
                ? 'Pain falls further across a case than within a single session, so relief appears to carry over between visits.'
                : 'Most of the drop across a case is the drop within one session, so pain appears to return between visits. Worth looking at what happens between sessions.';
        }

        return [
            'has_data' => $sessions > 0,
            'relief' => $relief,
            'relief_sessions' => $sessions,
            'relief_sparse' => $sessions > 0 && $sessions < self::PAIN_MIN_SESSIONS,
            'lasting' => $lasting,
            'lasting_cases' => $cases,
            'lasting_sparse' => $cases > 0 && $cases < self::PAIN_MIN_CASES,
            'min_sessions' => self::PAIN_MIN_SESSIONS,
            'min_cases' => self::PAIN_MIN_CASES,
            'reading' => $reading,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function previousPeriod(Carbon $from, Carbon $to): array
    {
        return ResolvesPeriodDateRange::previous($from, $to);
    }

    /**
     * @param  list<float>  $values
     */
    private function medianOf(array $values): float
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2;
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

    private function percentOrNull(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round(($part / $whole) * 100) : null;
    }

    /**
     * A no-show percentage, or null when the denominator is too small for one
     * to mean anything (see {@see NO_SHOW_MIN_SAMPLE}).
     */
    private function rateAboveMinSample(int $missed, int $rated): ?int
    {
        return $rated >= self::NO_SHOW_MIN_SAMPLE ? $this->percentOrNull($missed, $rated) : null;
    }

    /**
     * Heat level 0–4 for a no-show rate cell (null = no rated appointments).
     */
    private function noShowLevel(?int $rate): int
    {
        return match (true) {
            $rate === null => 0,
            $rate === 0 => 1,
            $rate < 15 => 2,
            $rate < 30 => 3,
            default => 4,
        };
    }

    /**
     * @param  array<int, int>  $countsByValue  value => frequency
     */
    private function medianFromCounts(array $countsByValue): ?int
    {
        $total = array_sum($countsByValue);

        if ($total === 0) {
            return null;
        }

        ksort($countsByValue);
        $midpoint = (int) ceil($total / 2);
        $running = 0;

        foreach ($countsByValue as $value => $count) {
            $running += $count;

            if ($running >= $midpoint) {
                return (int) $value;
            }
        }

        return null;
    }
}
