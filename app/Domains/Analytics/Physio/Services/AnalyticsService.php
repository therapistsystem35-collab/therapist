<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Services;

use App\Core\Analytics\Support\HalfHourPeakHours;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Presenters\AnalyticsWidgetPresenter;
use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Analytics\Physio\Support\AnalyticsSeriesMath;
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

        $statCards = AnalyticsWidgetPresenter::presentStatCards($pack['stat_cards'], $pack['stat_cards_previous']);
        $unbookedPatients = $this->getUnbookedPatients($filter);
        $busiest = AnalyticsWidgetPresenter::presentBusiestDays($pack['busiest_days']);

        return [
            'statCards' => $statCards,
            'caseCompletionRate' => AnalyticsWidgetPresenter::presentCaseCompletionRate($filter, $pack['case_completion_rate']),
            'clinicalPainChange' => AnalyticsWidgetPresenter::presentClinicalPainChange($pack['pain_change']),
            'unbookedPatients' => $unbookedPatients,
            'remindersSent' => AnalyticsWidgetPresenter::presentRemindersSentStat(
                $pack['reminders_sent'],
                $pack['reminders_sent_previous'],
            ),
            'exerciseUsage' => AnalyticsWidgetPresenter::presentExerciseUsage($pack['exercise_usage']),
            'bodyAreas' => AnalyticsWidgetPresenter::presentBodyAreas($pack['body_areas']),
            'keyInsight' => AnalyticsWidgetPresenter::presentKeyInsight(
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

        return AnalyticsWidgetPresenter::presentStatCards($current, $previous);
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

        return AnalyticsWidgetPresenter::presentRemindersSentStat($current, $previous);
    }

    /**
     * Reminder volume chart, bucketed and trimmed exactly like booked vs completed.
     *
     * @return array{has_data: bool, labels: list<string>, sent: list<int>, sparse: bool}
     */
    public function getRemindersSentSeries(AnalyticsFilterData $filter): array
    {
        $result = $this->repository->getRemindersSent($filter->therapistId, $filter->from, $filter->to);

        $trimmed = AnalyticsSeriesMath::trimPeriodSeries($result['labels'], ['sent' => $result['sent']]);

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

        $trimmed = AnalyticsSeriesMath::trimPeriodSeries(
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
                $intensityRate = AnalyticsSeriesMath::percentOrNull($cellMissed, $cellRated);

                $cells[] = [
                    'rate' => $rate,
                    'intensity_rate' => $intensityRate,
                    'missed' => $cellMissed,
                    'attended' => $cellAttended,
                    'rated' => $cellRated,
                    'sparse' => $cellRated > 0 && $cellRated < self::NO_SHOW_MIN_SAMPLE,
                    'level' => AnalyticsSeriesMath::noShowLevel($intensityRate),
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
            'hours' => array_map(fn (int $hour): array => ['hour' => $hour, 'label' => AnalyticsSeriesMath::formatHourLabel($hour)], $hours),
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
            'median_days' => AnalyticsSeriesMath::medianFromCounts($valid),
            'same_day_share' => AnalyticsSeriesMath::percentOrNull($counts[0], $total),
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

        $trimmed = AnalyticsSeriesMath::trimPeriodSeries($result['labels'], [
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
            $labels[] = AnalyticsSeriesMath::formatHourLabel($hour);
            $counts[] = (int) ($rows->get($hour)['count'] ?? 0);
        }

        $hasData = array_sum($counts) > 0;

        return [
            'has_data' => $hasData,
            'labels' => $labels,
            'counts' => $counts,
            ...AnalyticsSeriesMath::uniquePeakMeta($counts),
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
            $labels[] = AnalyticsSeriesMath::formatHourLabel($hour);
            $counts[] = $count;
            $cumulative[] = $running;
        }

        $total = $running;
        $meta = AnalyticsSeriesMath::uniquePeakMeta($counts);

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
        return AnalyticsWidgetPresenter::presentCaseCompletionRate(
            $filter,
            $this->repository->getCaseCompletionRate(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
    }

    public function getBusiestDays(AnalyticsFilterData $filter): array
    {
        return AnalyticsWidgetPresenter::presentBusiestDays(
            $this->repository->getBusiestDays(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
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
        return AnalyticsWidgetPresenter::presentExerciseUsage(
            $this->repository->getExerciseUsage(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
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
        return AnalyticsWidgetPresenter::presentBodyAreas(
            $this->repository->getBodyAreas(
                $filter->therapistId,
                $filter->from,
                $filter->to,
            ),
        );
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

        return AnalyticsWidgetPresenter::presentKeyInsight($filter, $busiest, $unbooked, $current, $previous);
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
        return AnalyticsWidgetPresenter::presentClinicalPainChange(
            $this->repository->getPainChange($filter->therapistId, $filter->from, $filter->to),
        );
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function previousPeriod(Carbon $from, Carbon $to): array
    {
        return ResolvesPeriodDateRange::previous($from, $to);
    }

    /**
     * A no-show percentage, or null when the denominator is too small for one
     * to mean anything (see {@see NO_SHOW_MIN_SAMPLE}).
     */
    private function rateAboveMinSample(int $missed, int $rated): ?int
    {
        return $rated >= self::NO_SHOW_MIN_SAMPLE ? AnalyticsSeriesMath::percentOrNull($missed, $rated) : null;
    }
}
