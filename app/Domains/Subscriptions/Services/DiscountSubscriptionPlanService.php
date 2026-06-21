<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateDiscountStatusDTO;
use App\Domains\Subscriptions\Events\DiscountSubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\DiscountSubscriptionPlanStatusChanged;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\IDiscountSubscriptionPlanService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use Illuminate\Support\Facades\Event;

class DiscountSubscriptionPlanService implements IDiscountSubscriptionPlanService
{
    public function __construct(
        private readonly IDiscountSubscriptionPlanRepository $discountRepository,
    ) {}

    public function createDiscount(CreateDiscountSubscriptionPlanDTO $dto): DiscountSubscriptionPlan
    {
        $discount = $this->discountRepository->create($dto->toArray());

        Event::dispatch(new DiscountSubscriptionPlanCreated($discount));

        return $discount;
    }

    public function updateStatus(UpdateDiscountStatusDTO $dto): DiscountSubscriptionPlan
    {
        $discount = $this->discountRepository->findById($dto->discountId);

        $updated = $this->discountRepository->update($discount, ['is_active' => $dto->isActive]);

        Event::dispatch(new DiscountSubscriptionPlanStatusChanged($updated));

        return $updated;
    }
}
