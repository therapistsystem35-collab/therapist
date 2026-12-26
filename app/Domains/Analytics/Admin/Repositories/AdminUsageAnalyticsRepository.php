<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reads user_activity_hours: when therapists use the app, in their practice zone. */
final class AdminUsageAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /** First day user_activity_hours has data, or null. */
    public function trackingStartedOn(): ?string
    {
        $date = DB::table('user_activity_hours')->min('activity_date');

        return $date !== null ? (string) $date : null;
    }

    /**
     * Therapist-hours per ISO weekday (1 = Monday) and hour, summed over the period's dates.
     *
     * @return list<array{dow: int, hour: int, total: int}>
     */
    public function hourCells(AnalyticsPeriod $period): array
    {
        return $this->scoped($period)
            ->selectRaw('EXTRACT(ISODOW FROM activity_date)::int AS dow, hour, COUNT(*) AS total')
            ->groupBy('dow', 'hour')
            ->get()
            ->map(static fn (object $row): array => ['dow' => (int) $row->dow, 'hour' => (int) $row->hour, 'total' => (int) $row->total])
            ->all();
    }

    /**
     * Distinct (therapist, date) pairs per ISO weekday.
     *
     * @return array<int, int> dow => count
     */
    public function weekdayActive(AnalyticsPeriod $period): array
    {
        return $this->scoped($period)
            ->selectRaw('EXTRACT(ISODOW FROM activity_date)::int AS dow, COUNT(DISTINCT (user_id, activity_date)) AS total')
            ->groupBy('dow')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->dow => (int) $row->total])
            ->all();
    }

    /** @return array{therapists: int, active_days: int} distinct therapists and distinct (therapist, date) pairs */
    public function summary(AnalyticsPeriod $period): array
    {
        $row = $this->scoped($period)
            ->selectRaw('COUNT(DISTINCT user_id) AS therapists, COUNT(DISTINCT (user_id, activity_date)) AS active_days')
            ->first();

        return ['therapists' => (int) ($row->therapists ?? 0), 'active_days' => (int) ($row->active_days ?? 0)];
    }

    /** @return array<int, int> therapist user id => distinct active hours */
    public function activeHoursByTherapist(AnalyticsPeriod $period): array
    {
        return $this->scoped($period)
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'user_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function scoped(AnalyticsPeriod $period): Builder
    {
        $query = DB::table('user_activity_hours')
            ->where('activity_date', '>=', $period->dateFrom())
            ->where('activity_date', '<', $period->effectiveDateTo());

        return $this->facts->scopeOwnedFact($query, 'user_activity_hours.user_id', $period);
    }
}
