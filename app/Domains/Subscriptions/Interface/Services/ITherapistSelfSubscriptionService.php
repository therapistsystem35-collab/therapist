<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Models\Subscription;

interface ITherapistSelfSubscriptionService
{
    public function subscribeViaDemoPayment(SubscribeTherapistPlanData $data): Subscription;
}
