<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\DTO\TherapistSubscribeResult;
use App\Domains\Subscriptions\Interface\Services\ITherapistSelfSubscriptionService;

final class SubscribeTherapistToPlanAction
{
    public function __construct(
        private readonly ITherapistSelfSubscriptionService $selfSubscriptionService,
    ) {}

    public function execute(SubscribeTherapistPlanData $data): TherapistSubscribeResult
    {
        return $this->selfSubscriptionService->subscribe($data);
    }
}
