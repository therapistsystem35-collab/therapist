<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminSessionAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistFactsRepository;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminSessionAnalyticsRepository implements IAdminSessionAnalyticsRepository
{
    public function __construct(
        private readonly IAdminTherapistFactsRepository $facts,
    ) {}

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

    public function completedCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        return (int) $this->appointments($period, $previous)
            ->where('status', 'completed')
            ->count();
    }

    public function heatmapCells(AnalyticsPeriod $period): array
    {
        return $this->appointments($period)
            ->where('status', '!=', 'cancelled')
            ->selectRaw('EXTRACT(ISODOW FROM appointment_schedules.date)::int AS dow')
            ->selectRaw('EXTRACT(HOUR FROM appointment_schedules.time)::int AS hour')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('dow', 'hour')
            ->get()
            ->map(static fn (object $row): array => [
                'dow' => (int) $row->dow,
                'hour' => (int) $row->hour,
                'total' => (int) $row->total,
            ])
            ->all();
    }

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
