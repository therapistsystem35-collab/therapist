<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class DeleteSubscriptionPlanDTO
{
    public function __construct(
        public int $planId,
    ) {}
}
