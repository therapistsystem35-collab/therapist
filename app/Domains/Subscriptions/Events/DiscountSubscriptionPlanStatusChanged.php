<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class DiscountSubscriptionPlanStatusChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DiscountSubscriptionPlan $discount,
    ) {}
}
