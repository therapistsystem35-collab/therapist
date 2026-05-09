<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class SubscriptionPlanDeleted
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $deletedAttributes
     */
    public function __construct(
        public int $subscriptionPlanId,
        public array $deletedAttributes,
    ) {}
}
