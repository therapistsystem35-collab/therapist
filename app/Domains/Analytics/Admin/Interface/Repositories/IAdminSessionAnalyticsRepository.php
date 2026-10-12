<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Support\Collection;

interface IAdminSessionAnalyticsRepository
{
    /**
     * Per bucket: confirmed (completed by a therapist), auto (completed by the
     * end-time job), missed, cancelled.
     *
     * @return Collection<int, object{bucket_key: string, confirmed: int, auto: int, missed: int, cancelled: int}>
     */
    public function sessionSeries(AnalyticsPeriod $period): Collection;

    /** Completed sessions (confirmed plus auto) in the window. */
    public function completedCount(AnalyticsPeriod $period, bool $previous = false): int;

    /**
     * Sessions by ISO weekday (1 = Monday) and practice wall-clock hour, cancelled excluded.
     *
     * @return list<array{dow: int, hour: int, total: int}>
     */
    public function heatmapCells(AnalyticsPeriod $period): array;

    /** @return array<int, int> therapist user id => completed sessions in the period */
    public function completedByTherapist(AnalyticsPeriod $period): array;

    /** @return array<int, true> therapist user ids that ever had an appointment */
    public function therapistIdsWithAppointments(): array;
}
