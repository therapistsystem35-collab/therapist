<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\DeleteSubscriptionPlanDTO;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;

final class DeleteSubscriptionPlanAction
{
    public function __construct(
        private readonly ISubscriptionPlanService $planService,
    ) {}

    public function execute(DeleteSubscriptionPlanDTO $dto): void
    {
        $this->planService->deletePlan($dto->planId);
    }
}
