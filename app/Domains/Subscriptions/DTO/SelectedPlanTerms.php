<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class SelectedPlanTerms
{
    public function __construct(
        public ?int $durationMonths,
        public ?int $durationDays,
        public ?int $customDurationMonths,
        public ?float $customDiscountPercent,
        public ?int $discountId,
    ) {}
}
