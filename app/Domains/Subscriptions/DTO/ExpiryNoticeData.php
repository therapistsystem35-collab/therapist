<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class ExpiryNoticeData
{
    public function __construct(
        public bool $showPlanGrace,
        public bool $showAiExpiry,
        public int $planGraceDaysRemaining,
        public string $subscriptionPath,
        public string $billingPath,
    ) {}

    public function shouldShowModal(): bool
    {
        return $this->showPlanGrace || $this->showAiExpiry;
    }

    public function isCombined(): bool
    {
        return $this->showPlanGrace && $this->showAiExpiry;
    }
}
