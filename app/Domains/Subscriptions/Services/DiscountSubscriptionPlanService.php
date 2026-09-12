<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateDiscountStatusDTO;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\IDiscountSubscriptionPlanService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;

class DiscountSubscriptionPlanService implements IDiscountSubscriptionPlanService
{
    public function __construct(
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
    ) {}

    public function createDiscount(CreateDiscountSubscriptionPlanDTO $dto): DiscountSubscriptionPlan
    {
        return $this->discountRepository->create($dto->toArray());
    }

    public function updateStatus(UpdateDiscountStatusDTO $dto): DiscountSubscriptionPlan
    {
        $discount = $this->discountRepository->findById($dto->discountId);

        return $this->discountRepository->update($discount, ['is_active' => $dto->isActive]);
    }
}
