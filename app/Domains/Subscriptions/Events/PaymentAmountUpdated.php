<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class PaymentAmountUpdated
{
    use Dispatchable;

    public function __construct(
        public int $paymentId,
        public float $previousAmount,
        public float $currentAmount,
        public string $currency,
        public ?string $paidAtMonth,
    ) {}
}
