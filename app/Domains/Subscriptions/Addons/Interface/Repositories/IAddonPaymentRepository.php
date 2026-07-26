<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Interface\Repositories;

use App\Domains\Subscriptions\Addons\Models\AddonPayment;

interface IAddonPaymentRepository
{
    public function create(array $data): AddonPayment;

    public function update(AddonPayment $payment, array $data): AddonPayment;

    public function findById(int $paymentId): ?AddonPayment;

    public function hasPaidPaymentForAddon(int $therapistAddonId): bool;
}
