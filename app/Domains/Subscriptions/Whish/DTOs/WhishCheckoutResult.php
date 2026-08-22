<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\DTOs;

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;

readonly class WhishCheckoutResult
{
    public function __construct(
        public WhishPaymentIntent $intent,
        public string $collectUrl,
    ) {}
}
