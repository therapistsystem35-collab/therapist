<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\UpdateDiscountStatusDTO;
use App\Domains\Subscriptions\Interface\Services\IDiscountSubscriptionPlanService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;

class UpdateDiscountSubscriptionPlanStatusAction
{
    public function __construct(
        private readonly IDiscountSubscriptionPlanService $discountService,
    ) {}

    public function execute(UpdateDiscountStatusDTO $dto): DiscountSubscriptionPlan
    {
        return $this->discountService->updateStatus($dto);
    }
}
