<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Gateways;

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;

interface ISubscriptionPaymentGateway
{
    public function charge(Subscription $subscription, float $amount, string $currency = 'USD'): Payment;
}
