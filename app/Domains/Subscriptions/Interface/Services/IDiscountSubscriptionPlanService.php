<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateDiscountStatusDTO;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;

interface IDiscountSubscriptionPlanService
{
    public function createDiscount(CreateDiscountSubscriptionPlanDTO $dto): DiscountSubscriptionPlan;

    public function updateStatus(UpdateDiscountStatusDTO $dto): DiscountSubscriptionPlan;
}
