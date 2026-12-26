<?php

declare(strict_types=1);

namespace App\Core\Audit\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Models\Payment;

final class RecordPaymentAmountAuditLogs
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function handle(PaymentAmountUpdated $event): void
    {
        $this->auditLogService->log(
            AuditAction::PaymentAmountUpdated,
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
