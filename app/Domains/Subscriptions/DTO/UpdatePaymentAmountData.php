<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class UpdatePaymentAmountData
{
    public function __construct(
        public int $paymentId,
        public float $amount,
    ) {}
}
