<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Repositories;

use App\Core\Audit\Repositories\AuditLogRepository;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    public const ANALYTICS_TTL_SECONDS = 120;

    private const INACTIVE_PATIENTS_TTL_SECONDS = 300;

    /**
     * Hard cap for the Analysis page inactive-patients table.
     * Full set remains available via queued / dedicated export paths.
     */
    public const UI_INACTIVE_LIST_LIMIT = 25;

    /**
     * Per-process memoization of the analytics version integer, keyed by therapist ID.
     * Cleared by bustAnalyticsCache() so that a write followed by a read on the same
     * request (e.g. in tests or a future same-request flow) always sees the new version.
     *
     * @var array<int, int>
     */
    private static array $versionCache = [];

    public static function inactivePatientsCacheKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:inactive_patients";
    }

    public static function cacheVersionKey(int $therapistId): string
    {
        return "analytics:version:{$therapistId}";
    }

    /**
     * Public API (interface contract + external test callers) — always reads from
     * the cache store so it reflects the current version at the exact call site.
     */
    public static function metricCacheKey(int $therapistId, string $metric, Carbon $from, Carbon $to): string
    {
        $version = (int) Cache::get(self::cacheVersionKey($therapistId), 0);

        return self::buildMetricCacheKey($therapistId, $metric, $from, $to, $version);
    }

    public static function bustAnalyticsCache(int $therapistId): void
    {
        if (! Cache::has(self::cacheVersionKey($therapistId))) {
            Cache::put(self::cacheVersionKey($therapistId), 0);
        }

        Cache::increment(self::cacheVersionKey($therapistId));

        // Invalidate the memoized version so the next rememberForPeriod() call on this
        // process re-reads the incremented value rather than serving a stale key.
        unset(self::$versionCache[$therapistId]);
    }

    /**
     * Inactive-patients list is a separate (non-versioned) key — bust it when
     * appointment/session activity changes without orphaning all period metrics.
     */
    public static function forgetInactivePatientsCache(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        Cache::forget(self::inactivePatientsCacheKey($therapistId));
    }

    /**
     * Assembles the versioned metric cache key from a pre-resolved version integer.
     * Used internally to avoid repeating the key-format string.
     */
    private static function buildMetricCacheKey(int $therapistId, string $metric, Carbon $from, Carbon $to, int $version): string
    {
        return 'analytics:'.$therapistId.':v'.$version.':'.$metric.':'.$from->toDateString().':'.$to->toDateString();
    }

    /**
     * Returns the analytics version integer for $therapistId, reading it from the
     * cache store at most once per process per therapist ID per cache-bust cycle.
     * This reduces 10+ Cache::get(versionKey) calls per loadAnalytics() to 1.
     */
    private static function resolvedVersion(int $therapistId): int
    {
        if (! array_key_exists($therapistId, self::$versionCache)) {
            self::$versionCache[$therapistId] = (int) Cache::get(self::cacheVersionKey($therapistId), 0);
        }

        return self::$versionCache[$therapistId];
    }

    /**
     * @template T of array
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function rememberForPeriod(
        string $metric,
        int $therapistId,
        Carbon $from,
        Carbon $to,
        callable $callback,
    ): array {
        return Cache::remember(
            self::buildMetricCacheKey($therapistId, $metric, $from, $to, self::resolvedVersion($therapistId)),
            self::ANALYTICS_TTL_SECONDS,
            $callback,
        );
    }

    public function getStatCards(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'stat-cards',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $fromDate = $from->toDateString();
                $toDate = $to->toDateString();

                $sessionsCompleted = AppointmentSchedule::query()
                    ->where('therapist_id', $therapistId)
                    ->where('status', AppointmentStatus::Completed->value)
                    ->whereBetween('date', [$fromDate, $toDate])
                    ->count();

                $newPatients = Patient::query()
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                    ->count();

                // Patients whose case window overlaps the selected period.
                $activePatients = app(PatientCaseMetricsRepository::class)->countPatientsWithOpenCaseDuring(
                    $therapistId,
                    $from,
                    $to,
                );

                // Non-cancelled / non-missed appointments in the selected range.
                $sessionsInPeriod = app(AppointmentRepository::class)->countForWeek(
                    $therapistId,
                    $fromDate,
                    $toDate,
                );

                return [
                    'sessions_completed' => $sessionsCompleted,
                    'new_patients' => $newPatients,
                    'active_patients' => $activePatients,
                    'sessions_in_period' => $sessionsInPeriod,
                ];
            },
        );
    }

    public function getPreviousPeriodStats(int $therapistId, Carbon $prevFrom, Carbon $prevTo): array
    {
        return $this->getStatCards($therapistId, $prevFrom, $prevTo);
    }

    public function getSessionsOverTime(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'sessions-over-time',
            $therapistId,
            $from,
            $to,
            fn (): array => $this->querySessionsOverTime($therapistId, $from, $to),
        );
    }

    private function querySessionsOverTime(int $therapistId, Carbon $from, Carbon $to): array
    {
        $groupByDay = $this->usesDailyPeriodBuckets($from, $to);

        $query = AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', [
                AppointmentStatus::Completed->value,
                AppointmentStatus::Cancelled->value,
                AppointmentStatus::Missed->value,
            ]);

        if ($groupByDay) {
            $rows = $query
                ->select([
                    DB::raw('date::date AS period_bucket'),
                    'status',
                    DB::raw('COUNT(*) AS total'),
                ])
                ->groupBy('period_bucket', 'status')
                ->orderBy('period_bucket')
                ->get();
        } else {
            $rows = $query
                ->select([
                    DB::raw("DATE_TRUNC('month', date) AS period_bucket"),
                    'status',
                    DB::raw('COUNT(*) AS total'),
                ])
                ->groupBy('period_bucket', 'status')
                ->orderBy('period_bucket')
                ->get();
        }

        $grouped = [];

        foreach ($rows as $row) {
            $bucket = Carbon::parse((string) $row->period_bucket);
            $periodKey = $groupByDay ? $bucket->format('Y-m-d') : $bucket->format('Y-m');
            $periodLabel = $groupByDay ? $bucket->format('M d') : $bucket->format('M Y');

            $grouped[$periodKey] ??= [
                'month_key' => $periodKey,
                'month' => $periodLabel,
                'period_label' => $periodLabel,
                'completed' => 0,
                'cancelled' => 0,
                'noshow' => 0,
            ];

            $status = $row->status instanceof AppointmentStatus
                ? $row->status->value
                : (string) $row->status;

            $count = (int) $row->total;

            match ($status) {
                AppointmentStatus::Completed->value => $grouped[$periodKey]['completed'] = $count,
                AppointmentStatus::Cancelled->value => $grouped[$periodKey]['cancelled'] = $count,
                AppointmentStatus::Missed->value => $grouped[$periodKey]['noshow'] = $count,
                default => null,
            };
        }

        return array_values($grouped);
    }

    public function getBookedVsCompleted(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'booked-vs-completed',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $fromDate = $from->toDateString();
                $toDate = $to->toDateString();
                $cancelled = AppointmentStatus::Cancelled->value;
                $completedStatus = AppointmentStatus::Completed->value;
                $groupByDay = $this->usesDailyPeriodBuckets($from, $to);

                $base = AppointmentSchedule::query()
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$fromDate, $toDate]);

                $rows = $groupByDay
                    ? (clone $base)
                        ->selectRaw('date::date AS period_bucket')
                        ->selectRaw('SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) AS booked', [$cancelled])
                        ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [$completedStatus])
                        ->groupBy('period_bucket')
                        ->orderBy('period_bucket')
                        ->get()
                    : (clone $base)
                        ->selectRaw("DATE_TRUNC('month', date) AS period_bucket")
                        ->selectRaw('SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) AS booked', [$cancelled])
                        ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [$completedStatus])
                        ->groupBy('period_bucket')
                        ->orderBy('period_bucket')
                        ->get();

                $grouped = [];

                foreach ($rows as $row) {
                    $periodKey = $this->periodKeyFromBucket((string) $row->period_bucket, $groupByDay);
                    $grouped[$periodKey] = [
                        'booked' => (int) $row->booked,
                        'completed' => (int) $row->completed,
                    ];
                }

                return $this->fillPeriodSeries($from, $to, $grouped, ['booked', 'completed']);
            },
        );
    }

    /**
     * WhatsApp reminders sent (handed to the provider) for appointments dated
     * in the period, bucketed by appointment date with the same day/month
     * buckets as the booked-vs-completed chart.
     *
     * @return array{labels: list<string>, sent: list<int>}
     */
    public function getRemindersSent(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'reminders-sent',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $counts = app(AuditLogRepository::class)->reminderSentCountsByAppointmentDate(
                    $therapistId,
                    $from,
                    $to,
                    $this->usesDailyPeriodBuckets($from, $to),
                );

                $grouped = [];
                foreach ($counts as $bucketKey => $count) {
                    $grouped[$bucketKey] = ['sent' => $count];
                }

                return $this->fillPeriodSeries($from, $to, $grouped, ['sent']);
            },
        );
    }

    public function getAppointmentStatusBreakdown(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'appointment-status',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = AppointmentSchedule::query()
                    ->select(['status', DB::raw('COUNT(*) AS total')])
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->groupBy('status')
                    ->get();

                $breakdown = [
                    'completed' => 0,
                    'cancelled' => 0,
                    'noshow' => 0,
                    'scheduled' => 0,
                ];

                foreach ($rows as $row) {
                    $status = $row->status instanceof AppointmentStatus
                        ? $row->status->value
                        : (string) $row->status;
                    $count = (int) $row->total;

                    match ($status) {
                        AppointmentStatus::Completed->value => $breakdown['completed'] = $count,
                        AppointmentStatus::Cancelled->value => $breakdown['cancelled'] = $count,
                        AppointmentStatus::Missed->value => $breakdown['noshow'] = $count,
                        AppointmentStatus::Scheduled->value => $breakdown['scheduled'] = $count,
                        default => null,
                    };
                }

                return $breakdown;
            },
        );
    }

    public function getCasesOpenedVsClosed(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'cases-opened-closed',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $fromDate = $from->toDateString();
                $toDate = $to->toDateString();
                $groupByDay = $this->usesDailyPeriodBuckets($from, $to);

                $openedBucket = $this->injuryPeriodBucketExpression($groupByDay, 'injuries.injury_date');
                $closedBucket = $this->injuryPeriodBucketExpression($groupByDay, 'injuries.end_date');

                $openedRows = $this->injuriesForTherapist($therapistId)
                    ->select([
                        DB::raw("{$openedBucket} AS period_bucket"),
                        DB::raw('COUNT(*) AS total'),
                    ])
                    ->whereNotNull('injuries.injury_date')
                    ->whereBetween('injuries.injury_date', [$fromDate, $toDate])
                    ->groupBy('period_bucket')
                    ->orderBy('period_bucket')
                    ->get();

                $closedRows = $this->injuriesForTherapist($therapistId)
                    ->select([
                        DB::raw("{$closedBucket} AS period_bucket"),
                        DB::raw('COUNT(*) AS total'),
                    ])
                    ->whereNotNull('injuries.end_date')
                    ->whereBetween('injuries.end_date', [$fromDate, $toDate])
                    ->groupBy('period_bucket')
                    ->orderBy('period_bucket')
                    ->get();

                $grouped = [];

                foreach ($openedRows as $row) {
                    $periodKey = $this->periodKeyFromBucket((string) $row->period_bucket, $groupByDay);
                    $grouped[$periodKey] ??= ['opened' => 0, 'closed' => 0];
                    $grouped[$periodKey]['opened'] = (int) $row->total;
                }

                foreach ($closedRows as $row) {
                    $periodKey = $this->periodKeyFromBucket((string) $row->period_bucket, $groupByDay);
                    $grouped[$periodKey] ??= ['opened' => 0, 'closed' => 0];
                    $grouped[$periodKey]['closed'] = (int) $row->total;
                }

                return $this->fillPeriodSeries($from, $to, $grouped, ['opened', 'closed']);
            },
        );
    }

    public function getPeakHours(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'peak-hours',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = AppointmentSchedule::query()
                    ->select([
                        DB::raw('EXTRACT(HOUR FROM time) AS hour_bucket'),
                        DB::raw('COUNT(*) AS total'),
                    ])
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->groupBy('hour_bucket')
                    ->orderBy('hour_bucket')
                    ->get();

                return $rows->map(static fn ($row): array => [
                    'hour' => (int) $row->hour_bucket,
                    'count' => (int) $row->total,
                ])->all();
            },
        );
    }

    public function getBodyAreas(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'body-areas',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = $this->injuriesForTherapist($therapistId)
                    ->select(['injuries.body_area', DB::raw('COUNT(*) AS total')])
                    ->whereNotNull('injuries.injury_date')
                    ->whereBetween('injuries.injury_date', [$from->toDateString(), $to->toDateString()])
                    ->whereNotNull('injuries.body_area')
                    ->where('injuries.body_area', '!=', '')
                    ->groupBy('injuries.body_area')
                    ->orderByDesc('total')
                    ->limit(7)
                    ->get();

                return $rows->map(static fn ($row): array => [
                    'body_area' => (string) $row->body_area,
                    'count' => (int) $row->total,
                ])->all();
            },
        );
    }

    public function getCaseSeverity(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'case-severity',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = $this->injuriesForTherapist($therapistId)
                    ->select(['injuries.severity', DB::raw('COUNT(*) AS total')])
                    ->whereNotNull('injuries.injury_date')
                    ->whereBetween('injuries.injury_date', [$from->toDateString(), $to->toDateString()])
                    ->whereNotNull('injuries.severity')
                    ->where('injuries.severity', '!=', '')
                    ->groupBy('injuries.severity')
                    ->get();

                return $rows->map(static fn ($row): array => [
                    'severity' => (string) $row->severity,
                    'count' => (int) $row->total,
                ])->all();
            },
        );
    }

    public function getAvgSessionsPerCase(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'avg-sessions-per-case',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $baseQuery = WorkoutSession::query()
                    ->join('injuries', 'workout_sessions.injury_id', '=', 'injuries.id')
                    ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
                    ->where('patients.therapist_id', $therapistId)
                    ->whereBetween('workout_sessions.session_date', [$from->toDateString(), $to->toDateString()]);

                $sessionCount = (int) (clone $baseQuery)->count('workout_sessions.id');
                $caseCount = (int) (clone $baseQuery)->distinct('workout_sessions.injury_id')->count('workout_sessions.injury_id');

                $average = $caseCount > 0
                    ? round($sessionCount / $caseCount, 1)
                    : 0.0;

                $monthlyRows = WorkoutSession::query()
                    ->select([
                        DB::raw("DATE_TRUNC('month', workout_sessions.session_date) AS month_bucket"),
                        DB::raw('COUNT(workout_sessions.id) AS session_count'),
                        DB::raw('COUNT(DISTINCT workout_sessions.injury_id) AS case_count'),
                    ])
                    ->join('injuries', 'workout_sessions.injury_id', '=', 'injuries.id')
                    ->join('patients', 'injuries.user_id', '=', 'patients.user_id')
                    ->where('patients.therapist_id', $therapistId)
                    ->whereBetween('workout_sessions.session_date', [$from->toDateString(), $to->toDateString()])
                    ->groupBy('month_bucket')
                    ->orderBy('month_bucket')
                    ->get();

                $monthly = $monthlyRows->map(static function ($row): array {
                    $caseCount = (int) $row->case_count;
                    $sessionCount = (int) $row->session_count;

                    return [
                        'month_key' => Carbon::parse((string) $row->month_bucket)->format('Y-m'),
                        'month' => Carbon::parse((string) $row->month_bucket)->format('M Y'),
                        'avg' => $caseCount > 0
                            ? round($sessionCount / $caseCount, 1)
                            : 0.0,
                    ];
                })->all();

                return [
                    'average' => $average,
                    'monthly' => $monthly,
                ];
            },
        );
    }

    public function getCaseCompletionRate(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'case-completion-rate',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $fromDate = $from->toDateString();
                $toDate = $to->toDateString();

                $closedThisPeriod = (int) $this->injuriesForTherapist($therapistId)
                    ->whereNotNull('injuries.end_date')
                    ->whereBetween('injuries.end_date', [$fromDate, $toDate])
                    ->count();

                $totalActive = (int) $this->injuriesForTherapist($therapistId)
                    ->where('injuries.status', 'active')
                    ->count();

                $caseloadInPeriod = (int) $this->injuriesForTherapist($therapistId)
                    ->where('injuries.injury_date', '<=', $toDate)
                    ->where(function ($query) use ($fromDate): void {
                        $query->whereNull('injuries.end_date')
                            ->orWhere('injuries.end_date', '>=', $fromDate);
                    })
                    ->count();

                $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
                $prevTo = $from->copy()->subDay()->endOfDay();
                $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();

                $previousClosed = (int) $this->injuriesForTherapist($therapistId)
                    ->whereNotNull('injuries.end_date')
                    ->whereBetween('injuries.end_date', [$prevFrom->toDateString(), $prevTo->toDateString()])
                    ->count();

                return [
                    'closed_this_period' => $closedThisPeriod,
                    'total_active' => $totalActive,
                    'caseload_in_period' => $caseloadInPeriod,
                    'previous_closed' => $previousClosed,
                ];
            },
        );
    }

    public function getBusiestDays(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'busiest-days',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = AppointmentSchedule::query()
                    ->select([
                        DB::raw('EXTRACT(DOW FROM date) AS dow'),
                        DB::raw('COUNT(*) AS total'),
                    ])
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->groupBy('dow')
                    ->get();

                return $rows->map(static fn ($row): array => [
                    'dow' => (int) $row->dow,
                    'count' => (int) $row->total,
                ])->all();
            },
        );
    }

    /**
     * Cached Analysis UI payload: lapsed patients (capped) + total flagged count.
     * Definition lives in {@see PatientCaseMetricsRepository::findLapsedPatientsForTherapist()}.
     *
     * @return array{patients: list<array<string, mixed>>, flagged_count: int}
     */
    public function getInactivePatients(int $therapistId): array
    {
        return Cache::remember(
            self::inactivePatientsCacheKey($therapistId),
            self::INACTIVE_PATIENTS_TTL_SECONDS,
            static function () use ($therapistId): array {
                $metrics = app(PatientCaseMetricsRepository::class);

                return [
                    'patients' => $metrics->findLapsedPatientsForTherapist($therapistId, self::UI_INACTIVE_LIST_LIMIT),
                    'flagged_count' => $metrics->countLapsedPatientsForTherapist($therapistId),
                ];
            },
        );
    }

    /**
     * Unbounded lapsed-patient list for Excel/PDF export.
     *
     * @return list<array<string, mixed>>
     */
    public function getInactivePatientsForExport(int $therapistId): array
    {
        return app(PatientCaseMetricsRepository::class)->findLapsedPatientsForTherapist($therapistId);
    }

    /**
     * Cases owned by this therapist, for live (non-trashed) patient links.
     *
     * A patient user can be linked to several therapists (one patients row
     * per therapist), so joining on user_id alone would pull in other
     * therapists' cases. Same pairing as
     * {@see PatientCaseMetricsRepository::pendingFollowUpsQuery()}.
     */
    private function injuriesForTherapist(int $therapistId)
    {
        return Injury::query()
            ->join('patients', function ($join): void {
                $join->on('injuries.user_id', '=', 'patients.user_id')
                    ->on('injuries.therapist_id', '=', 'patients.therapist_id');
            })
            ->where('injuries.therapist_id', $therapistId)
            ->whereNull('patients.deleted_at');
    }

    private function usesDailyPeriodBuckets(Carbon $from, Carbon $to): bool
    {
        return $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1 <= 31;
    }

    private function injuryPeriodBucketExpression(bool $groupByDay, string $column): string
    {
        return match ($groupByDay) {
            true => "{$column}::date",
            false => "DATE_TRUNC('month', {$column})",
        };
    }

    private function periodKeyFromBucket(string $bucket, bool $groupByDay): string
    {
        $parsed = Carbon::parse($bucket);

        return $groupByDay ? $parsed->format('Y-m-d') : $parsed->format('Y-m');
    }

    /**
     * @param  array<string, array<string, int>>  $grouped
     * @param  list<string>  $valueKeys
     * @return array{labels: list<string>, ...}
     */
    private function fillPeriodSeries(Carbon $from, Carbon $to, array $grouped, array $valueKeys): array
    {
        $fromDay = $from->copy()->startOfDay();
        $toDay = $to->copy()->startOfDay();
        $groupByDay = $this->usesDailyPeriodBuckets($from, $to);

        $labels = [];
        $series = array_fill_keys($valueKeys, []);

        if ($groupByDay) {
            $current = $fromDay->copy();
            while ($current->lte($toDay)) {
                $periodKey = $current->format('Y-m-d');
                $labels[] = $current->format('M d');
                foreach ($valueKeys as $key) {
                    $series[$key][] = (int) ($grouped[$periodKey][$key] ?? 0);
                }
                $current->addDay();
            }
        } else {
            $current = $fromDay->copy()->startOfMonth();
            $end = $toDay->copy()->startOfMonth();
            while ($current->lte($end)) {
                $periodKey = $current->format('Y-m');
                $labels[] = $current->format('M Y');
                foreach ($valueKeys as $key) {
                    $series[$key][] = (int) ($grouped[$periodKey][$key] ?? 0);
                }
                $current->addMonth();
            }
        }

        return [
            'labels' => $labels,
            ...$series,
        ];
    }
}
