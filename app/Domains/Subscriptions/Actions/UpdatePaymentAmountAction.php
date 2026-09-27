<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\UpdatePaymentAmountData;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Models\Payment;

final class UpdatePaymentAmountAction
{
    public function __construct(
        private readonly IPaymentRepository $paymentRepository,
    ) {}

    public function execute(UpdatePaymentAmountData $data): Payment
    {
        $payment = $this->paymentRepository->findById($data->paymentId);
        $previousAmount = round((float) $payment->amount, 2);
        $roundedAmount = round($data->amount, 2);

        if ($previousAmount === $roundedAmount) {
            return $payment;
        }

        $updated = $this->paymentRepository->update($payment, [
            'amount' => $roundedAmount,
        ]);

        PaymentAmountUpdated::dispatch(
            paymentId: (int) $updated->id,
            previousAmount: $previousAmount,
            currentAmount: $roundedAmount,
            currency: strtoupper((string) ($updated->currency ?: 'USD')),
            paidAtMonth: $updated->paid_at?->format('Y-m'),
        );

        return $updated;
    }
}
