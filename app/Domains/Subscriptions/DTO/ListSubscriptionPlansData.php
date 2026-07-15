<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

/**
 * Query parameters for admin subscription plan list filters.
 */
final readonly class ListSubscriptionPlansData
{
    public function __construct(
        public ?bool $isActive = null,
        public ?int $billingMonths = null,
    ) {}
}
