<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Services\Contracts;

use App\Domains\Subscriptions\Whish\DTOs\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\DTOs\WhishCheckoutResult;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;

interface IWhishCheckoutService
{
    public function startCheckout(StartWhishCheckoutData $data): WhishCheckoutResult;

    public function handleSuccessCallback(string $externalId): WhishPaymentIntent;

    public function handleFailureCallback(string $externalId): WhishPaymentIntent;

    public function refreshStatus(string $externalId): WhishPaymentIntent;
}
