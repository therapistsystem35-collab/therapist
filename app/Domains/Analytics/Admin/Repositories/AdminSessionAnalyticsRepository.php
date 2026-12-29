<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminSessionAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /**
     * Per bucket: confirmed (completed by a therapist), auto (completed by the
     * end-time job), missed, cancelled.
     *
     * @return Collection<int, object{bucket_key: string, confirmed: int, auto: int, missed: int, cancelled: int}>
     */
    public function sessionSeries(AnalyticsPeriod $period): Collection
    {
        $confirmed = Rules::SOURCE_CONFIRMED;

        return $this->appointments($period)
            ->leftJoinLateral($this->facts->completionSource(), 'completion')
            ->selectRaw(AnalyticsBuckets::keySql($period, 'appointment_schedules.date').' AS bucket_key')
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'completed' AND completion.source = '{$confirmed}') AS confirmed")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'completed' AND (completion.source IS NULL OR completion.source <> '{$confirmed}')) AS auto")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'missed') AS missed")
            ->selectRaw("COUNT(*) FILTER (WHERE appointment_schedules.status = 'cancelled') AS cancelled")
            ->groupBy('bucket_key')
            ->get();
    }

    /** Completed sessions (confirmed plus auto) in the window. */
    public function completedCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        return (int) $this->appointments($period, $previous)
            ->where('status', 'completed')
            ->count();
    }

    /**
     * When sessions happen, cancelled excluded, in one statement (the rows are read once):
     *  - cells: sessions by ISO weekday (1 = Monday) and practice wall-clock start hour;
     *  - slots: session minutes inside each half hour of the practice day (0 = 00:00-00:29 …
     *    47 = 23:30-23:59; slots without sessions omitted). A session counts in every slot
     *    it runs through (start time plus duration), cut at 24:00.
     *
     * @return array{cells: list<array{dow: int, hour: int, total: int}>, slots: array<int, int>}
     */
    public function sessionTimeProfile(AnalyticsPeriod $period): array
    {
        $sessions = $this->appointments($period)
            ->where('appointment_schedules.status', '!=', 'cancelled')
            ->select('appointment_schedules.date AS session_date', 'appointment_schedules.time AS session_time', 'appointment_schedules.duration');

        $rows = DB::select(<<<SQL
            WITH sessions AS ({$sessions->toSql()}),
            timed AS (
                SELECT
                    EXTRACT(ISODOW FROM session_date)::int AS dow,
                    EXTRACT(HOUR FROM session_time)::int AS hour,
                    FLOOR(EXTRACT(EPOCH FROM session_time) / 60)::int AS start_min,
                    LEAST(FLOOR(EXTRACT(EPOCH FROM session_time) / 60)::int + GREATEST(COALESCE(duration, 0), 0), 1440) AS end_min
                FROM sessions
            )
            SELECT 'cell'::text AS kind, dow AS a, hour AS b, COUNT(*) AS value
            FROM timed
            GROUP BY dow, hour
            UNION ALL
            SELECT 'slot'::text, slots.slot, NULL::int, SUM(LEAST(timed.end_min, (slots.slot + 1) * 30) - GREATEST(timed.start_min, slots.slot * 30))
            FROM timed
            CROSS JOIN LATERAL generate_series(timed.start_min / 30, (timed.end_min - 1) / 30) AS slots(slot)
            WHERE timed.end_min > timed.start_min
            GROUP BY slots.slot
            SQL, $sessions->getBindings());

        $cells = [];
        $slots = [];

        foreach ($rows as $row) {
            if ($row->kind === 'cell') {
                $cells[] = ['dow' => (int) $row->a, 'hour' => (int) $row->b, 'total' => (int) $row->value];
            } else {
                $slots[(int) $row->a] = (int) $row->value;
            }
        }

        return ['cells' => $cells, 'slots' => $slots];
    }

    /** @return array<int, int> therapist user id => completed sessions in the period */
    public function completedByTherapist(AnalyticsPeriod $period): array
    {
        return $this->appointments($period)
            ->where('status', 'completed')
            ->groupBy('appointment_schedules.therapist_id')
            ->selectRaw('appointment_schedules.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /** @return array<int, true> therapist user ids that ever had an appointment */
    public function therapistIdsWithAppointments(): array
    {
        return DB::table('appointment_schedules')
            ->distinct()
            ->pluck('therapist_id')
            ->mapWithKeys(static fn (mixed $id): array => [(int) $id => true])
            ->all();
    }

    /** Appointments by practice date. The end never passes today. */
    private function appointments(AnalyticsPeriod $period, bool $previous = false): Builder
    {
        $query = DB::table('appointment_schedules')
            ->where('appointment_schedules.date', '>=', $previous ? $period->previousDateFrom() : $period->dateFrom())
            ->where('appointment_schedules.date', '<', $previous ? $period->previousDateTo() : $period->effectiveDateTo());

        return $this->facts->scopeOwnedFact($query, 'appointment_schedules.therapist_id', $period);
    }
}
