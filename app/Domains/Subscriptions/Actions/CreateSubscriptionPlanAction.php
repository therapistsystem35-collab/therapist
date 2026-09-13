<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

class CreateSubscriptionPlanAction
{
    public function __construct(
        private readonly SubscriptionPlanService $planService,
    ) {}

    public function execute(CreateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        return $this->planService->createPlan($dto);
    }
}
