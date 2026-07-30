<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Listeners;

use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Services\FeatureAccessService;

final class BustPlanFeaturesCacheListener
{
    public function handle(SubscriptionPlanUpdated $event): void
    {
        FeatureAccessService::bustPlanFeaturesCache($event->subscriptionPlanId);
    }
}
