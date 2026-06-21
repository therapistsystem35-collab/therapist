<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\Interface\Services\IDiscountSubscriptionPlanService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;

class CreateDiscountSubscriptionPlanAction
{
    public function __construct(
        private readonly IDiscountSubscriptionPlanService $discountService,
    ) {}

    public function execute(CreateDiscountSubscriptionPlanDTO $dto): DiscountSubscriptionPlan
    {
        return $this->discountService->createDiscount($dto);
    }
}
