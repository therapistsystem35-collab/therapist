<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;

interface IAdminSubscriptionAnalyticsRepository
{
    /** Therapists with a subscription cancelled inside the window. */
    public function cancelledCount(AnalyticsPeriod $period, bool $previous = false): int;

    /**
     * Paid revenue per currency; payers = distinct therapists who paid in the window.
     *
     * @return list<array{currency: string, amount: float, payers: int}>
     */
    public function revenue(AnalyticsPeriod $period, bool $previous = false): array;

    /** @return list<array{currency: string, amount: float}> */
    public function refunds(AnalyticsPeriod $period, bool $previous = false): array;
}
