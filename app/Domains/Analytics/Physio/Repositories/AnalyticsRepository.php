<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Repositories;

use App\Core\Analytics\Support\HalfHourPeakHours;
use App\Core\Audit\Repositories\AuditLogRepository;
use App\Core\Export\ResolvesPeriodDateRange;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Sessions\Repositories\Concerns\BuildsExerciseSessionUsageQuery;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    use BuildsExerciseSessionUsageQuery;

    public const ANALYTICS_TTL_SECONDS = 120;

    /** Rows in the "Exercise library usage" panel. */
    public const EXERCISE_USAGE_LIMIT = 10;

    /** Bars in the "Body areas treated" panel. */
    public const BODY_AREAS_LIMIT = 7;

    /** UI + briefing fetch size for {@see getPendingFollowUps()}. */
    public const PENDING_FOLLOW_UPS_UI_LIMIT = 6;

    private const PATIENT_LIST_TTL_SECONDS = 300;

    /**
     * Hard cap for the Analysis page mid-treatment patient table.
     * Full set remains available via queued / dedicated export paths.
     */
    public const UI_PATIENT_LIST_LIMIT = 25;

    /**
     * Per-process memoization of the analytics version integer, keyed by therapist ID.
     * Cleared by bustAnalyticsCache() so that a write followed by a read on the same
     * request (e.g. in tests or a future same-request flow) always sees the new version.
     *
     * @var array<int, int>
     */
    private static array $versionCache = [];

    public static function unbookedPatientsCacheKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:unbooked_open_case_patients";
    }

    /**
     * Dashboard / daily-briefing pending follow-ups (lapsed open cases).
     * Non-versioned, same bust sites as the unbooked list.
     */
    public static function pendingFollowUpsCacheKey(int $therapistId): string
    {
        return "therapist:{$therapistId}:pending_follow_ups";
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
     * The mid-treatment list is a separate (non-versioned) key — bust it when
     * appointment/session activity changes without orphaning all period metrics.
     */
    public static function forgetUnbookedPatientsCache(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        Cache::forget(self::unbookedPatientsCacheKey($therapistId));
    }

    public static function forgetPendingFollowUpsCache(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        Cache::forget(self::pendingFollowUpsCacheKey($therapistId));
    }

    /**
     * After a write to one therapist's patients, cases, appointments or sessions: bumps the metric
     * cache version and drops the patient-activity lists. A therapist id of 0 or less does nothing.
     */
    public static function forgetTherapist(int $therapistId): void
    {
        if ($therapistId <= 0) {
            return;
        }

        self::bustAnalyticsCache($therapistId);
        self::forgetPatientActivityListCaches($therapistId);
    }

    /**
     * Drops both patient-activity list caches (unbooked + pending follow-ups).
     * Prefer this from analytics observers so a new list key cannot be forgotten.
     */
    public static function forgetPatientActivityListCaches(int $therapistId): void
    {
        self::forgetUnbookedPatientsCache($therapistId);
        self::forgetPendingFollowUpsCache($therapistId);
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

    /**
     * Single versioned cache entry for Analysis first paint. Seeds the same
     * underlying metric keys via their getters so deferred charts stay warm.
     *
     * @return array{
     *     stat_cards: array<string, int>,
     *     stat_cards_previous: array<string, int>,
     *     case_completion_rate: array<string, int>,
     *     pain_change: array<string, mixed>,
     *     reminders_sent: array{labels: list<string>, sent: list<int>},
     *     reminders_sent_previous: array{labels: list<string>, sent: list<int>},
     *     exercise_usage: list<array<string, mixed>>,
     *     body_areas: list<array<string, mixed>>,
     *     busiest_days: list<array{dow: int, count: int}>,
     * }
     */
    public function getDashboardSummaryPack(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'dashboard-summary',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous($from, $to);

                return [
                    'stat_cards' => $this->getStatCards($therapistId, $from, $to),
                    'stat_cards_previous' => $this->getStatCards($therapistId, $prevFrom, $prevTo),
                    'case_completion_rate' => $this->getCaseCompletionRate($therapistId, $from, $to),
                    'pain_change' => $this->getPainChange($therapistId, $from, $to),
                    'reminders_sent' => $this->getRemindersSent($therapistId, $from, $to),
                    'reminders_sent_previous' => $this->getRemindersSent($therapistId, $prevFrom, $prevTo),
                    'exercise_usage' => $this->getExerciseUsage($therapistId, $from, $to),
                    'body_areas' => $this->getBodyAreas($therapistId, $from, $to),
                    'busiest_days' => $this->getBusiestDays($therapistId, $from, $to),
                ];
            },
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
                    ->whereBetween('date', [$fromDate, $toDate])
                    ->where('status', AppointmentStatus::Completed->value)
                    ->count();

                $newPatients = Patient::query()
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                    ->count();

                $activePatients = app(PatientCaseMetricsRepository::class)->countPatientsWithOpenCaseDuring($therapistId, $from, $to);

                $sessionsInPeriod = app(AppointmentRepository::class)->countHeldInRange(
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

    /**
     * Appointments dated in the period, per day/month bucket, split by status.
     *
     * @return array{labels: list<string>, completed: list<int>, missed: list<int>, cancelled: list<int>}
     */
    public function getAppointmentsByStatus(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'appointments-by-status',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $groupByDay = $this->usesDailyPeriodBuckets($from, $to);
                $bucket = $groupByDay ? 'date::date' : "DATE_TRUNC('month', date)";
                $rows = AppointmentSchedule::query()
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->whereIn('status', [
                        AppointmentStatus::Completed->value,
                        AppointmentStatus::Missed->value,
                        AppointmentStatus::Cancelled->value,
                    ])
                    ->selectRaw("{$bucket} AS period_bucket")
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [AppointmentStatus::Completed->value])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS missed', [AppointmentStatus::Missed->value])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled', [AppointmentStatus::Cancelled->value])
                    ->groupBy('period_bucket')
                    ->orderBy('period_bucket')
                    ->get();

                $keys = ['completed', 'missed', 'cancelled'];
                $grouped = [];

                foreach ($rows as $row) {
                    $periodKey = $this->periodKeyFromBucket((string) $row->period_bucket, $groupByDay);
                    foreach ($keys as $key) {
                        $grouped[$periodKey][$key] = (int) $row->{$key};
                    }
                }

                return $this->fillPeriodSeries($from, $to, $grouped, $keys);
            },
        );
    }

    /**
     * Attendance outcomes of appointments in the period, by ISO weekday
     * (1 = Monday) and start hour.
     *
     * @return list<array{dow: int, hour: int, missed: int, attended: int}>
     */
    public function getNoShowBySlot(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'no-show-by-slot',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                return AppointmentSchedule::query()
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::Missed->value])
                    ->selectRaw('EXTRACT(ISODOW FROM date) AS dow')
                    ->selectRaw('EXTRACT(HOUR FROM time) AS hour')
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS missed', [AppointmentStatus::Missed->value])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS attended', [AppointmentStatus::Completed->value])
                    ->groupBy('dow', 'hour')
                    ->get()
                    ->map(static fn ($row): array => [
                        'dow' => (int) $row->dow,
                        'hour' => (int) $row->hour,
                        'missed' => (int) $row->missed,
                        'attended' => (int) $row->attended,
                    ])
                    ->all();
            },
        );
    }

    /**
     * Booking lead time in whole days: appointment date minus the date the
     * row was created (app time zone), for appointments dated in the period,
     * all statuses. A reschedule overwrites date/time, so lead time is
     * measured to the current appointment date. Negative values are
     * backdated entries (logged after the fact).
     *
     * @return array<int, int> lead days => appointment count
     */
    public function getBookingLeadTimes(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'booking-lead-times',
            $therapistId,
            $from,
            $to,
            fn (): array => AppointmentSchedule::query()
                ->where('therapist_id', $therapistId)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('(date - created_at::date) AS lead_days')
                ->selectRaw('COUNT(*) AS total')
                ->groupBy('lead_days')
                ->pluck('total', 'lead_days')
                ->mapWithKeys(static fn (mixed $total, mixed $days): array => [(int) $days => (int) $total])
                ->all(),
        );
    }

    /**
     * Cached "mid-treatment, nothing booked" payload (capped list + total).
     * Definition lives in {@see PatientCaseMetricsRepository::findUnbookedOpenCasePatientsForTherapist()}.
     *
     * @return array{patients: list<array<string, mixed>>, flagged_count: int}
     */
    public function getUnbookedOpenCasePatients(int $therapistId): array
    {
        return Cache::remember(
            self::unbookedPatientsCacheKey($therapistId),
            self::PATIENT_LIST_TTL_SECONDS,
            static function () use ($therapistId): array {
                $metrics = app(PatientCaseMetricsRepository::class);

                return [
                    'patients' => $metrics->findUnbookedOpenCasePatientsForTherapist($therapistId, self::UI_PATIENT_LIST_LIMIT),
                    'flagged_count' => $metrics->countUnbookedOpenCasePatientsForTherapist($therapistId),
                ];
            },
        );
    }

    /**
     * Cached pending follow-ups for Dashboard + daily briefing (limit 6).
     * Batch mail path keeps calling {@see PatientCaseMetricsRepository::findAllPendingFollowUpsForTherapist()} uncached.
     *
     * @return list<array{
     *     patient_id: int,
     *     patient_name: string,
     *     patient_initials: string,
     *     case_id: int,
     *     case_title: string,
     *     case_status: string,
     *     last_session_date: string|null,
     *     days_since_last_session: int|null,
     * }>
     */
    public function getPendingFollowUps(int $therapistId, int $limit = self::PENDING_FOLLOW_UPS_UI_LIMIT): array
    {
        $limit = max(1, min($limit, self::PENDING_FOLLOW_UPS_UI_LIMIT));

        /** @var list<array<string, mixed>> $rows */
        $rows = Cache::remember(
            self::pendingFollowUpsCacheKey($therapistId),
            self::PATIENT_LIST_TTL_SECONDS,
            static function () use ($therapistId): array {
                return app(PatientCaseMetricsRepository::class)
                    ->findPendingFollowUpsForTherapist($therapistId, self::PENDING_FOLLOW_UPS_UI_LIMIT)
                    ->map(static fn ($row): array => [
                        'patient_id' => $row->patientId,
                        'patient_name' => $row->patientName,
                        'patient_initials' => $row->patientInitials,
                        'case_id' => $row->caseId,
                        'case_title' => $row->caseTitle,
                        'case_status' => $row->caseStatus,
                        'last_session_date' => $row->lastSessionDate?->toDateString(),
                        'days_since_last_session' => $row->daysSinceLastSession,
                    ])
                    ->values()
                    ->all();
            },
        );

        return array_slice($rows, 0, $limit);
    }

    /**
     * WhatsApp reminders sent (handed to the provider) during the period,
     * bucketed by send date.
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
                $counts = app(AuditLogRepository::class)->reminderSentCountsBySentDate(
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

    /**
     * Session minutes inside each half hour of the day (0 = 00:00-00:29 … 47 = 23:30-23:59),
     * cancelled excluded. A session counts in every half hour it runs through.
     *
     * @return array<int, int> slot => session minutes, slots without sessions omitted
     */
    public function getHalfHourMinutes(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'half-hour-minutes',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $sessions = DB::table('appointment_schedules')
                    ->select('time AS session_time', 'duration')
                    ->where('therapist_id', $therapistId)
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->where('status', '!=', AppointmentStatus::Cancelled->value);

                $minutes = [];

                foreach (DB::select(HalfHourPeakHours::minutesSql($sessions->toSql()), $sessions->getBindings()) as $row) {
                    $minutes[(int) $row->slot] = (int) $row->minutes;
                }

                return $minutes;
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

                $caseloadInPeriod = (int) $this->injuriesForTherapist($therapistId)
                    ->where('injuries.injury_date', '<=', $toDate)
                    ->where(function ($query) use ($fromDate): void {
                        $query->whereNull('injuries.end_date')
                            ->orWhere('injuries.end_date', '>=', $fromDate);
                    })
                    ->count();

                // Same comparison window as every other delta on the page.
                [$prevFrom, $prevTo] = ResolvesPeriodDateRange::previous($from, $to);

                $previousClosed = (int) $this->injuriesForTherapist($therapistId)
                    ->whereNotNull('injuries.end_date')
                    ->whereBetween('injuries.end_date', [$prevFrom->toDateString(), $prevTo->toDateString()])
                    ->count();

                return [
                    'closed_this_period' => $closedThisPeriod,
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
     * Soft cap for Excel/PDF export of mid-treatment unbooked patients.
     * Same spirit as {@see PatientCaseMetricsRepository::BATCH_PENDING_FOLLOW_UPS_MAX}.
     */
    public const int EXPORT_UNBOOKED_PATIENTS_MAX = 1_000;

    /**
     * Soft-capped "mid-treatment, nothing booked" list for Excel/PDF export.
     * UI list uses {@see UI_PATIENT_LIST_LIMIT}; export may run larger but never unbounded.
     *
     * @return list<array<string, mixed>>
     */
    public function getUnbookedOpenCasePatientsForExport(int $therapistId): array
    {
        return app(PatientCaseMetricsRepository::class)->findUnbookedOpenCasePatientsForTherapist(
            $therapistId,
            self::EXPORT_UNBOOKED_PATIENTS_MAX,
        );
    }

    /**
     * Top exercises by number of prescriptions over sessions dated in the
     * period, with the number of distinct patients each was used with.
     * Join shape and therapist scoping come from
     * {@see BuildsExerciseSessionUsageQuery::topExerciseUsageForTherapist()}.
     *
     * @return list<array{exercise_id: int, name: string, times_prescribed: int, patients: int}>
     */
    public function getExerciseUsage(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'exercise-usage',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $rows = $this->topExerciseUsageForTherapist($therapistId, $from, $to, self::EXERCISE_USAGE_LIMIT);

                if ($rows === []) {
                    return [];
                }

                $names = Exercise::query()
                    ->whereIn('id', array_column($rows, 'exercise_id'))
                    ->pluck('name', 'id');

                return array_values(array_map(
                    static fn (array $row): array => [
                        ...$row,
                        'name' => trim((string) ($names[$row['exercise_id']] ?? '')) !== ''
                            ? trim((string) $names[$row['exercise_id']])
                            : 'Exercise #'.$row['exercise_id'],
                    ],
                    $rows,
                ));
            },
        );
    }

    /**
     * Top body areas by case count for cases opened in the period.
     *
     * injuries.body_area is free text, so grouping is case- and
     * whitespace-insensitive: "Knee", "knee" and "knee " are one bucket.
     * Scoped through {@see injuriesForTherapist()} so another therapist's
     * cases and soft-deleted patient links are excluded.
     *
     * @return list<array{body_area: string, count: int}>
     */
    public function getBodyAreas(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'body-areas',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $normalized = 'LOWER(BTRIM(injuries.body_area))';

                $rows = $this->injuriesForTherapist($therapistId)
                    ->select([
                        DB::raw("{$normalized} AS body_area"),
                        DB::raw('COUNT(*) AS total'),
                    ])
                    ->whereNotNull('injuries.injury_date')
                    ->whereBetween('injuries.injury_date', [$from->toDateString(), $to->toDateString()])
                    ->whereNotNull('injuries.body_area')
                    ->whereRaw("BTRIM(injuries.body_area) <> ''")
                    ->groupByRaw($normalized)
                    ->orderByDesc('total')
                    ->orderByRaw("{$normalized}")
                    ->limit(self::BODY_AREAS_LIMIT)
                    ->get();

                return $rows->map(static fn ($row): array => [
                    'body_area' => (string) $row->body_area,
                    'count' => (int) $row->total,
                ])->all();
            },
        );
    }

    /**
     * Raw inputs for the Clinical insights pain card (see
     * AnalyticsService::getClinicalPainChange()).
     *
     * A session is "scored" when both pain_level_before and pain_level_after
     * are recorded; unscored sessions are ignored everywhere. Sessions must
     * belong to this therapist AND sit on one of this therapist's cases for a
     * live patient link — the same pairing as {@see injuriesForTherapist()}.
     *
     * - scored_sessions / relief_sum: over scored sessions dated in the period
     * - case_deltas: per case with >= 2 scored sessions in the period, the
     *   first session's pain_level_before minus the latest's pain_level_after
     *
     * @return array{scored_sessions: int, relief_sum: float, case_deltas: list<float>}
     */
    public function getPainChange(int $therapistId, Carbon $from, Carbon $to): array
    {
        return $this->rememberForPeriod(
            'pain-change',
            $therapistId,
            $from,
            $to,
            function () use ($therapistId, $from, $to): array {
                $scored = $this->injuriesForTherapist($therapistId)
                    ->join('workout_sessions', 'workout_sessions.injury_id', '=', 'injuries.id')
                    ->where('workout_sessions.therapist_id', $therapistId)
                    ->whereBetween('workout_sessions.session_date', [$from->toDateString(), $to->toDateString()])
                    ->whereNotNull('workout_sessions.pain_level_before')
                    ->whereNotNull('workout_sessions.pain_level_after');

                $totals = (clone $scored)
                    ->selectRaw('COUNT(*) AS scored_sessions')
                    ->selectRaw('COALESCE(SUM(workout_sessions.pain_level_before - workout_sessions.pain_level_after), 0) AS relief_sum')
                    ->toBase()
                    ->first();

                $ranked = (clone $scored)
                    ->select([
                        'workout_sessions.injury_id',
                        'workout_sessions.pain_level_before',
                        'workout_sessions.pain_level_after',
                    ])
                    ->selectRaw('ROW_NUMBER() OVER (PARTITION BY workout_sessions.injury_id ORDER BY workout_sessions.session_date, workout_sessions.id) AS rn_first')
                    ->selectRaw('ROW_NUMBER() OVER (PARTITION BY workout_sessions.injury_id ORDER BY workout_sessions.session_date DESC, workout_sessions.id DESC) AS rn_last')
                    ->selectRaw('COUNT(*) OVER (PARTITION BY workout_sessions.injury_id) AS scored_in_case')
                    ->toBase();

                $caseDeltas = DB::query()
                    ->fromSub($ranked, 'first_session')
                    ->joinSub($ranked, 'last_session', function ($join): void {
                        $join->on('last_session.injury_id', '=', 'first_session.injury_id')
                            ->where('last_session.rn_last', '=', 1);
                    })
                    ->where('first_session.rn_first', 1)
                    ->where('first_session.scored_in_case', '>=', 2)
                    ->selectRaw('first_session.pain_level_before - last_session.pain_level_after AS delta')
                    ->pluck('delta')
                    ->map(static fn (mixed $delta): float => (float) $delta)
                    ->values()
                    ->all();

                return [
                    'scored_sessions' => (int) ($totals->scored_sessions ?? 0),
                    'relief_sum' => (float) ($totals->relief_sum ?? 0),
                    'case_deltas' => $caseDeltas,
                ];
            },
        );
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
