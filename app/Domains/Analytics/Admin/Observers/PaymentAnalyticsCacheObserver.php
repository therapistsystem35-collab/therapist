<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Observers;

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Invalidates revenue analytics only when a payment starts affecting paid totals. */
final class PaymentAnalyticsCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly AdminAnalyticsSectionCache $cache,
    ) {}

    public function created(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Paid) {
            $this->cache->bumpVersion();
        }

        // Failed / overdue rows feed Admin Dashboard attention_stats.
        AdminDashboardService::forgetCaches();
    }

    public function updated(Payment $payment): void
    {
        if (! $payment->wasChanged('status')) {
            return;
        }

        if (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
            $this->cache->bumpVersion();
        }

        AdminDashboardService::forgetCaches();
    }
}
