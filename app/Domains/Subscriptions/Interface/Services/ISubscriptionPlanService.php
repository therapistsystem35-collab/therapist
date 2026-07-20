<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\PublicSubscriptionPlanData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

interface ISubscriptionPlanService
{
    public function createPlan(CreateSubscriptionPlanDTO $dto): SubscriptionPlan;

    public function updatePlan(int $planId, UpdateSubscriptionPlanDTO $dto): SubscriptionPlan;

    public function deletePlan(int $planId): void;

    /**
     * @return list<PublicSubscriptionPlanData>
     */
    public function listPubliclyAvailablePlans(): array;
}
