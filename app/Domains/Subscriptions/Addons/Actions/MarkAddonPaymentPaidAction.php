<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Actions;

use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonPaymentRepository;
use App\Domains\Subscriptions\Addons\Models\AddonPayment;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use DomainException;

final class MarkAddonPaymentPaidAction
{
    public function __construct(
        private readonly IAddonPaymentRepository $paymentRepository,
    ) {}

    public function execute(AddonPayment $payment, ?string $transactionId = null): AddonPayment
    {
        if ($payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        if ($payment->status === PaymentStatus::Refunded) {
            throw new DomainException('Refunded add-on payments cannot be marked paid.');
        }

        return $this->paymentRepository->update($payment, [
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'transaction_id' => $transactionId ?? $payment->transaction_id,
            'notes' => str_contains((string) $payment->notes, 'Renewal period')
                ? 'Renewal period — marked paid'
                : $payment->notes,
        ]);
    }
}
