<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Repositories;

use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonPaymentRepository;
use App\Domains\Subscriptions\Addons\Models\AddonPayment;
use App\Domains\Subscriptions\Enums\PaymentStatus;

final class AddonPaymentRepository implements IAddonPaymentRepository
{
    public function create(array $data): AddonPayment
    {
        return AddonPayment::query()->create($data);
    }

    public function update(AddonPayment $payment, array $data): AddonPayment
    {
        $payment->update($data);

        return $payment->refresh();
    }

    public function findById(int $paymentId): ?AddonPayment
    {
        return AddonPayment::query()
            ->with('therapistAddon')
            ->find($paymentId);
    }

    public function hasPaidPaymentForAddon(int $therapistAddonId): bool
    {
        return AddonPayment::query()
            ->where('therapist_addon_id', $therapistAddonId)
            ->where('status', PaymentStatus::Paid)
            ->exists();
    }
}
