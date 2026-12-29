<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use Illuminate\Support\Facades\Cache;

/**
 * booking_confirmed did not reach a new patient (spec 12.1, Part C item C1). Two ways in, one record:
 *
 *   send      SendBookingConfirmedWhatsAppJob::failed(), after its tries, or at once for an error a retry
 *             cannot fix (MessageDeliveryException::isPermanent()).
 *   delivery  Meta accepted the message, then the status webhook reported it failed
 *             (WhatsAppMessageFailed with the booking_request context).
 *
 * Writes `booking_request.confirmation_whatsapp_failed` with System as the actor and no phone or name, and
 * tells the therapist in-app so they call the patient. Said once per request. When the appointment was
 * cancelled or removed meanwhile there is nothing to call about: the audit row is written, the notice is not.
 *
 * Decides nothing about the request, so it takes no booking lock.
 */
final class BookingConfirmationFailureService
{
    public const string STAGE_SEND = 'send';

    public const string STAGE_DELIVERY = 'delivery';

    private const int ONCE_SECONDS = 86400;

    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly AuditLogService $audit,
        private readonly BookingNotificationService $notifications,
    ) {}

    public function record(int $requestId, string $stage, ?string $errorCode = null): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || ! Cache::add('booking:confirmation-failed:'.$requestId, true, self::ONCE_SECONDS)) {
            return;
        }

        $this->audit->log(
            action: AuditAction::BookingRequestConfirmationWhatsappFailed,
            newValues: array_filter([
                'channel' => 'whatsapp',
                'stage' => $stage,
                'error_code' => $errorCode !== null && $errorCode !== '' ? $errorCode : null,
                'date' => $request->date->toDateString(),
            ], fn (mixed $value): bool => $value !== null),
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::System,
            withoutActor: true,
        );

        $appointment = $request->appointment_schedule_id !== null
            ? AppointmentSchedule::query()->find($request->appointment_schedule_id)
            : null;

        if ($appointment?->status === AppointmentStatus::Scheduled) {
            $this->notifications->confirmationNotDelivered((int) $request->id);
        }
    }
}
