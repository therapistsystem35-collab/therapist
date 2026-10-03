<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Providers;

use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Domains\Subscriptions\Audit\SubscriptionPlanActivityEntityResolver;
use Illuminate\Support\ServiceProvider;

final class SubscriptionsServiceProvider extends ServiceProvider
{
    public function boot(ActivityEntityResolverRegistry $registry, SubscriptionPlanActivityEntityResolver $resolver): void
    {
        $registry->register($resolver);
    }
}
