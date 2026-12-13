<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

readonly class AssignPlanSubscriptionData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public int $planId,
        public ?int $durationMonths = null,
        public ?int $durationDays = null,
        public ?int $discountId = null,
        public ?int $customDurationMonths = null,
        public ?float $customDiscountPercent = null,
        public bool $keepRemainingDays = false,
    ) {}
}
