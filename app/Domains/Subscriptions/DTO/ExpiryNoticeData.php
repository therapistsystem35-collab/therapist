<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class ExpiryNoticeData
{
    public function __construct(
        public bool $showPlanGrace,
        public int $planGraceDaysRemaining,
        public string $subscriptionPath,
        public string $billingPath,
    ) {}

    public function shouldShowModal(): bool
    {
        return $this->showPlanGrace;
    }
}
