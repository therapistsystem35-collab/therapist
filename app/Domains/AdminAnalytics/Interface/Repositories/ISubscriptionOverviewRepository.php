<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Repositories;

interface ISubscriptionOverviewRepository
{
    /**
     * @return list<array{status: string, count: int}>
     */
    public function countByStatus(): array;

    /**
     * @return list<array{plan_name: string, count: int}>
     */
    public function countByPlan(): array;

    public function countPaidPayments(): int;
}
