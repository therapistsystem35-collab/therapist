<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IBookingSendGuard;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Support\BookingKnownState;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The "changed" or "cancelled" WhatsApp to a new patient, after the waiting time. Only the job holding the
 * latest token acts, on the state as it is now.
 */
final class SendBookingChangeNoticeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly string $token,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    public function handle(BookingPatientMessages $messages): void
    {
        $request = BookingRequest::query()->find($this->bookingRequestId);

        if ($request === null || $request->patient_notice_token !== $this->token) {
            return;
        }

        $appointment = AppointmentSchedule::query()->find($request->appointment_schedule_id);
        $current = BookingKnownState::of($appointment);
        $known = BookingKnownState::slot($request->patient_known_state);
        $news = $current !== null && $current !== $request->patient_known_state;

        $request->forceFill(['patient_notice_token' => null] + ($news ? ['patient_known_state' => $current] : []))->save();

        if (! $news) {
            // Moved and moved back: the patient knows this time already, so nothing goes out. Said in the log.
            if ($request->patient_type !== BookingPatientType::Returning && trim((string) $request->phone_e164) !== '') {
                app(IBookingSendGuard::class)->logNotSent($request, BookingPatientMessage::Changed->template()->metaName(), BookingSendDecision::SUPPRESSED_CHANGED_BACK, (string) $request->phone_e164);
            }

            return;
        }

        if ($current === BookingKnownState::CANCELLED) {
            // The date and time the patient knows, not where a moved appointment ended up before the cancel.
            $messages->send(BookingPatientMessage::Cancelled, $this->bookingRequestId, $appointment, $known);
        } else {
            $messages->send(BookingPatientMessage::Changed, $this->bookingRequestId, $appointment);
        }
    }
}
