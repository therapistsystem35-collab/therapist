<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Presenters;

use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Analytics\Physio\Support\AnalyticsSeriesMath;
use Illuminate\Support\Str;

/**
 * Shapes the repository rows of each physio analytics widget into what the Analysis page reads.
 * Pure: the same rows come from the cached first-paint pack (AnalyticsService::getFirstPaintDashboard)
 * or from a single widget's own query, and present the same way.
 */
final class AnalyticsWidgetPresenter
{
    /**
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return array<string, mixed>
     */
    public static function presentStatCards(array $current, array $previous): array
    {
        $sessionsTrend = AnalyticsSeriesMath::countTrendDelta($current['sessions_completed'], $previous['sessions_completed']);
        $activePatientsTrend = AnalyticsSeriesMath::countTrendDelta($current['active_patients'], $previous['active_patients']);
        $newTrend = AnalyticsSeriesMath::countTrendDelta($current['new_patients'], $previous['new_patients']);
        $sessionsInPeriodTrend = AnalyticsSeriesMath::countTrendDelta($current['sessions_in_period'], $previous['sessions_in_period']);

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
     * @param  array{labels: list<string>, sent: list<int>}  $current
     * @param  array{labels: list<string>, sent: list<int>}  $previous
     * @return array{count: int, trend: string, trend_up: bool}
     */
    public static function presentRemindersSentStat(array $current, array $previous): array
    {
        $currentCount = array_sum($current['sent']);
        $previousCount = array_sum($previous['sent']);
        $trend = AnalyticsSeriesMath::countTrendDelta($currentCount, $previousCount);

        return [
            'count' => $currentCount,
            'trend' => $trend['label'],
            'trend_up' => $trend['positive'],
        ];
    }

    /**
     * @param  array{closed_this_period: int, caseload_in_period: int, previous_closed: int}  $data
     * @return array<string, mixed>
     */
    public static function presentCaseCompletionRate(AnalyticsFilterData $filter, array $data): array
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

    /**
     * @param  list<array{dow: int, count: int}>  $rows
     * @return array{has_data: bool, labels: list<string>, counts: list<int>, peak_index?: int, ...}
     */
    public static function presentBusiestDays(array $rows): array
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
            ...AnalyticsSeriesMath::uniquePeakMeta($counts),
        ];
    }

    /**
     * @param  list<array{exercise_id: int, name: string, times_prescribed: int, patients: int}>  $rows
     * @return array<string, mixed>
     */
    public static function presentExerciseUsage(array $rows): array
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
     * @param  list<array{body_area: string, count: int}>  $rows
     * @return array<string, mixed>
     */
    public static function presentBodyAreas(array $rows): array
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
     * @param  array<string, mixed>  $busiest
     * @param  array<string, mixed>  $unbooked
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return array{message: string}
     */
    public static function presentKeyInsight(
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
            $busiestDay = AnalyticsSeriesMath::expandWeekdayLabel($busiest['labels'][$busiest['peak_index']] ?? '');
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
     * @param  array{scored_sessions: int, relief_sum: float, case_deltas: list<float|int|string>}  $data
     * @return array<string, mixed>
     */
    public static function presentClinicalPainChange(array $data): array
    {
        $sessions = (int) $data['scored_sessions'];
        $reliefSum = (float) $data['relief_sum'];
        $caseDeltas = array_map('floatval', $data['case_deltas']);
        $cases = count($caseDeltas);

        $relief = $sessions >= AnalyticsService::PAIN_MIN_SESSIONS
            ? round($reliefSum / $sessions, 1)
            : null;
        $lasting = $cases >= AnalyticsService::PAIN_MIN_CASES
            ? round(AnalyticsSeriesMath::medianOf($caseDeltas), 1)
            : null;

        $reading = null;
        if ($relief !== null && $lasting !== null) {
            $reading = $lasting - $relief >= AnalyticsService::PAIN_CARRY_OVER_POINTS
                ? 'Pain falls further across a case than within a single session, so relief appears to carry over between visits.'
                : 'Most of the drop across a case is the drop within one session, so pain appears to return between visits. Worth looking at what happens between sessions.';
        }

        return [
            'has_data' => $sessions > 0,
            'relief' => $relief,
            'relief_sessions' => $sessions,
            'relief_sparse' => $sessions > 0 && $sessions < AnalyticsService::PAIN_MIN_SESSIONS,
            'lasting' => $lasting,
            'lasting_cases' => $cases,
            'lasting_sparse' => $cases > 0 && $cases < AnalyticsService::PAIN_MIN_CASES,
            'min_sessions' => AnalyticsService::PAIN_MIN_SESSIONS,
            'min_cases' => AnalyticsService::PAIN_MIN_CASES,
            'reading' => $reading,
        ];
    }
}
