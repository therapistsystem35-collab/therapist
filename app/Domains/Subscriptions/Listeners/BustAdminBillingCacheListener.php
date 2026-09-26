<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Listeners;

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Services\AdminBillingService;

final class BustAdminBillingCacheListener
{
    public function handle(PaymentAmountUpdated $event): void
    {
        cache()->forget(AdminBillingService::STATS_GLOBAL_CACHE_KEY);

        $months = array_unique(array_filter([
            $event->paidAtMonth,
            now()->format('Y-m'),
        ]));

        foreach ($months as $month) {
            cache()->forget(AdminBillingService::MONTHLY_REVENUE_CACHE_PREFIX.$month);
        }

        cache()->forget(AdminAnalyticsService::CACHE_PREFIX.':revenue:availability');
    }
}
