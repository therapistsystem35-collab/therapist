<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class SubscriptionPlanUpdated
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $previousAttributes
     * @param  array<string, mixed>  $currentAttributes
     */
    public function __construct(
        public int $subscriptionPlanId,
        public array $previousAttributes,
        public array $currentAttributes,
    ) {}
}
