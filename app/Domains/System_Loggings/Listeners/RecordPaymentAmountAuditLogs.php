<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Listeners;

use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class RecordPaymentAmountAuditLogs
{
    private const ACTION_AMOUNT_UPDATED = 'payment.amount_updated';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(PaymentAmountUpdated $event): void
    {
        $this->auditLogService->log(
            self::ACTION_AMOUNT_UPDATED,
            null,
            null,
            [
                'amount' => $event->previousAmount,
                'currency' => $event->currency,
            ],
            [
                'amount' => $event->currentAmount,
                'currency' => $event->currency,
            ],
            Payment::class,
            $event->paymentId,
        );
    }
}
