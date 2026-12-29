<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Events\WhatsAppMessageFailed;

/**
 * Meta accepted a reminder, then reported it failed (for example the number has no WhatsApp).
 * reminder_sent_at stays: there is no automatic resend. The audit row lets the therapist see it.
 */
final class RecordFailedReminderDeliveryListener
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function handle(WhatsAppMessageFailed $event): void
    {
        if ($event->contextType !== MessageContext::APPOINTMENT) {
            return;
        }

        $appointment = AppointmentSchedule::query()->find($event->contextId);

        if ($appointment === null) {
            return;
        }

        $this->auditLogService->log(
            AuditAction::ReminderDeliveryFailed,
            $appointment,
            null,
            [],
            [
                'appointment_id' => (int) $appointment->id,
                'channel' => 'whatsapp',
                'template' => $event->template,
                'failure_reason' => 'delivery_failed',
                'error_code' => $event->errorCode,
                'error_title' => $event->errorTitle,
                'location_type' => $appointment->location_type->value,
            ],
        );
    }
}
