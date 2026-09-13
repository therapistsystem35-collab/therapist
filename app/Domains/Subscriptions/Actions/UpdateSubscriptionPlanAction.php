<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

class UpdateSubscriptionPlanAction
{
    public function __construct(
        private readonly SubscriptionPlanService $planService,
    ) {}

    public function execute(int $planId, UpdateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        return $this->planService->updatePlan($planId, $dto);
    }
}
