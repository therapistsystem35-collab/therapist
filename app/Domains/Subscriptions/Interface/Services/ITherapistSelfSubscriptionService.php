<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\DTO\TherapistSubscribeResult;

interface ITherapistSelfSubscriptionService
{
    public function subscribe(SubscribeTherapistPlanData $data): TherapistSubscribeResult;
}
