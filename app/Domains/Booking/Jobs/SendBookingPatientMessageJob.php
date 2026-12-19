<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPatientMessageBuilder;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One patient WhatsApp about an online booking, sent to the number the patient booked with (for a child,
 * the guardian who booked). Sent once per booking, kind and appointment time: a job run again does
 * nothing. Retried like the confirmation; a final failure tells the therapist to contact the patient.
 */
final class SendBookingPatientMessageJob implements ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const int REMEMBER_SECONDS = 2592000;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly string $kind,
        public readonly ?int $appointmentId,
        public readonly string $name,
        public readonly string $date,
        public readonly string $time,
        public readonly ?int $locationId,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(IMessageChannel $channel, BookingPatientMessageBuilder $builder, AdminSettingService $settings): void
    {
        $kind = BookingPatientMessage::from($this->kind);
        $request = BookingRequest::query()->with('therapist.therapistProfile')->find($this->bookingRequestId);

        // Changed and cancelled are sent once by what the patient knows (SendBookingChangeNoticeJob), so a
        // time moved to, left and moved to again is told again.
        $once = $kind === BookingPatientMessage::Accepted || $kind === BookingPatientMessage::Rejected || $kind === BookingPatientMessage::TimeProposed;

        if ($request === null || $request->purged_at !== null || ! BookingPatientMessages::enabled() || ($once && Cache::has($this->sentKey()))) {
            return;
        }

        // Withdrawn or answered before the queue got here: there is nothing left to offer. Already sent: once.
        if ($kind === BookingPatientMessage::TimeProposed && ($request->status !== BookingRequestStatus::TimeProposed || $request->proposal_sent_at !== null)) {
            return;
        }

        $appointment = $this->appointmentId !== null
            ? AppointmentSchedule::query()->with(['therapist.therapistProfile', 'therapistLocation'])->find($this->appointmentId)
            : null;

        // Undone or moved again before the queue got here: the newer action sends its own message.
        if ($kind->showsPlace() && ($appointment === null
            || $appointment->status !== AppointmentStatus::Scheduled
            || $appointment->date->toDateString() !== $this->date
            || substr((string) $appointment->time, 0, 5) !== $this->time)) {
            return;
        }

        if (! $settings->areWhatsAppRemindersEnabled()) {
            Log::info('Booking patient message skipped: WhatsApp messages are turned off.', ['booking_request_id' => $this->bookingRequestId]);

            return;
        }

        $phone = trim((string) ($request->phone_e164 ?? ''));

        if ($phone === '') {
            return;
        }

        $location = $this->locationId !== null ? TherapistLocation::withTrashed()->find($this->locationId) : null;

        try {
            $channel->send(new MessageData(
                to: $phone,
                body: '',
                template: $builder->build($kind, $request, $appointment, $location, $this->name, $this->date, $this->time),
                context: new MessageContext(MessageContext::BOOKING_REQUEST, (int) $request->id),
            ));
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return;
            }

            $this->fail($deferred->getPrevious() ?? $deferred);

            return;
        } catch (MessageDeliveryException $e) {
            if ($e->isPermanent()) {
                $this->fail($e);

                return;
            }

            throw $e;
        }

        Cache::put($this->sentKey(), true, self::REMEMBER_SECONDS);

        if ($kind === BookingPatientMessage::TimeProposed) {
            $request->forceFill(['proposal_sent_at' => now()])->save();
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->bookingRequestId, $this->kind, $this->appointmentId, $this->name, $this->date, $this->time, $this->locationId);
    }

    public function failed(Throwable $failure): void
    {
        try {
            SystemErrorReporter::report('booking.patient_message_failed', 'error', [
                'booking_request_id' => $this->bookingRequestId,
                'kind' => $this->kind,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must never escape the queue failure boundary.
        }

        try {
            app(BookingTherapistNotifier::class)->patientMessageNotDelivered($this->bookingRequestId);
        } catch (Throwable $e) {
            Log::warning('Booking patient message failure could not be recorded.', ['booking_request_id' => $this->bookingRequestId, 'exception_class' => $e::class]);
        }
    }

    private function sentKey(): string
    {
        return 'booking:patient-message:'.$this->bookingRequestId.':'.$this->kind.':'.$this->date.'T'.$this->time;
    }
}
