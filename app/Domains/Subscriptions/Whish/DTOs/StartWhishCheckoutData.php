<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\DTOs;

readonly class StartWhishCheckoutData
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $purpose,
        public float $amount,
        public string $currency,
        public string $invoice,
        public int $initiatedByUserId,
        public array $context = [],
    ) {}
}
