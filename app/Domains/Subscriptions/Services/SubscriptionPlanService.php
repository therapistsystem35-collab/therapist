<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

class SubscriptionPlanService implements ISubscriptionPlanService
{
    public function __construct(
        private readonly ISubscriptionPlanRepository $planRepository,
    ) {}

    public function createPlan(CreateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        return $this->planRepository->create($dto->toArray());
    }

    public function updatePlan(int $planId, UpdateSubscriptionPlanDTO $dto): SubscriptionPlan
    {
        $plan = $this->planRepository->findById($planId);

        return $this->planRepository->update($plan, $dto->toArray());
    }
}
