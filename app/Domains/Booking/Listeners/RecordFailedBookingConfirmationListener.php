<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Booking\Services\BookingConfirmationFailureService;

/**
 * Meta accepted a booking_confirmed message, then the status webhook reported it failed (for example the
 * number has no WhatsApp). The booking_request context is the confirmation's own; reminders keep theirs
 * (RecordFailedReminderDeliveryListener). Nothing is resent.
 */
final class RecordFailedBookingConfirmationListener
{
    public function __construct(private readonly BookingConfirmationFailureService $failures) {}

    public function handle(WhatsAppMessageFailed $event): void
    {
        if ($event->contextType !== MessageContext::BOOKING_REQUEST
            || ($event->template !== null && $event->template !== WhatsAppTemplate::BookingConfirmed->metaName())) {
            return;
        }

        $this->failures->record($event->contextId, BookingConfirmationFailureService::STAGE_DELIVERY, $event->errorCode);
    }
}
