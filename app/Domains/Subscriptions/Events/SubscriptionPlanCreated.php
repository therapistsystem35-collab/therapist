<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class SubscriptionPlanCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public SubscriptionPlan $plan,
    ) {}
}
