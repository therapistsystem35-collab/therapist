<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Observers;

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

/**
 * Infrastructure cache-invalidation observer for Subscription and
 * SubscriptionPlan: any assignment or change bumps the Admin Analytics cache
 * version, since plan and subscription state feed most sections.
 */
final class BillingAnalyticsCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly AdminAnalyticsSectionCache $cache,
    ) {}

    public function created(Model $model): void
    {
        $this->cache->bumpVersion();
    }

    public function updated(Model $model): void
    {
        $this->cache->bumpVersion();
    }

    public function deleted(Model $model): void
    {
        $this->cache->bumpVersion();
    }
}
