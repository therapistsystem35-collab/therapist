<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;

/** Reads user_activity_hours: when therapists use the app, in their practice zone. */
interface IAdminUsageAnalyticsRepository
{
    /** First day user_activity_hours has data, or null. */
    public function trackingStartedOn(): ?string;

    /**
     * Therapist-hours per ISO weekday (1 = Monday) and hour, summed over the period's dates.
     *
     * @return list<array{dow: int, hour: int, total: int}>
     */
    public function hourCells(AnalyticsPeriod $period): array;

    /**
     * Distinct (therapist, date) pairs per ISO weekday.
     *
     * @return array<int, int> dow => count
     */
    public function weekdayActive(AnalyticsPeriod $period): array;

    /** @return array{therapists: int, active_days: int} distinct therapists and distinct (therapist, date) pairs */
    public function summary(AnalyticsPeriod $period): array;

    /** @return array<int, int> therapist user id => distinct active hours */
    public function activeHoursByTherapist(AnalyticsPeriod $period): array;
}
