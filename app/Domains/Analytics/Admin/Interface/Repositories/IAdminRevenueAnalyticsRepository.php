<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;

interface IAdminRevenueAnalyticsRepository
{
    /**
     * Every subscription of a non-deleted therapist, oldest first per therapist,
     * scoped by the period's plan and therapist filters. Timestamps are stored
     * wall-clock strings; `paid_currency` is null when the subscription has no
     * real (non-demo) paid payment.
     *
     * @return list<array{
     *     id: int, therapist_id: int, plan_id: int|null, plan_name: string|null, is_free_trial: bool,
     *     duration: int|null, duration_days: int|null, total_price: float, status: string,
     *     created_at: string, cancelled_at: string|null, updated_at: string|null,
     *     profile_ends_at: string|null, paid_currency: string|null
     * }>
     */
    public function subscriptionHistory(AnalyticsPeriod $period): array;
}
