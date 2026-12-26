<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IBookingSendGuard;
use App\Domains\Booking\Jobs\Concerns\GuardsBookingSends;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingConfirmationFailureService;
use App\Domains\Settings\Services\AdminSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The booking_confirmed WhatsApp to a new patient whose online request the therapist accepted
 * (spec 12.1). Same layout, parameters and map/contact buttons as the clinic reminder, built by
 * the same builder, sent to the number the patient booked with.
 *
 * The admin WhatsApp switch applies, like reminders. Dispatched after commit, so a rolled back accept sends nothing.
 *
 * A send error a retry cannot fix (MessageDeliveryException::isPermanent(): an invalid number, not a
 * WhatsApp user, a policy or template refusal) fails the job at once; any other error keeps the 3 tries.
 * Either way failed() audits it and tells the therapist. A failure Meta reports later through the webhook
 * reaches the same record through RecordFailedBookingConfirmationListener.
 */
final class SendBookingConfirmedWhatsAppJob implements ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use GuardsBookingSends;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $appointmentId,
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

    public function handle(
        IMessageChannel $channel,
        AppointmentWhatsAppMessageBuilder $builder,
        AdminSettingService $adminSettingService,
        AuditLogService $auditLogService,
    ): void {
        $guard = app(IBookingSendGuard::class);
        $clock = app(AppointmentClock::class);
        $request = BookingRequest::query()->find($this->bookingRequestId);
        $appointment = AppointmentSchedule::query()
            ->with(['therapist.therapistProfile', 'therapistLocation'])
            ->find($this->appointmentId);

        if ($request === null
            || $appointment === null
            || $request->patient_type !== BookingPatientType::New
            || $request->purged_at !== null
            || $appointment->status !== AppointmentStatus::Scheduled) {
            return;
        }

        if (! $adminSettingService->areWhatsAppRemindersEnabled()) {
            Log::info('Booking confirmation WhatsApp skipped: WhatsApp messages are turned off.', ['booking_request_id' => $this->bookingRequestId]);

            return;
        }

        $phone = trim((string) ($request->phone_e164 ?? ''));

        if ($phone === '') {
            return;
        }

        // The name the therapist saved on the file, not the one typed on the public page.
        $name = trim((string) $appointment->patient?->user?->fullName());
        $name = $name !== '' ? $name : trim((string) ($request->full_name ?? ''));
        $location = $appointment->therapistLocation ?? $request->therapistLocation;
        $message = $builder->build($appointment, $location, $name !== '' ? $name : 'Patient', WhatsAppTemplate::BookingConfirmed);

        $templateKey = WhatsAppTemplate::BookingConfirmed->metaName();
        $claim = 'booking:confirmed-whatsapp:'.$this->bookingRequestId.':'.$this->appointmentId;

        // Atomic: a second run of this confirmation, or one still sending, does nothing.
        if (! $this->claimBookingSend($claim)) {
            $guard->logNotSent($request, $templateKey, BookingSendDecision::SUPPRESSED_DUPLICATE, $phone);

            return;
        }

        $sent = false;
        $start = $clock->localToInstant($appointment->date->toDateString(), substr((string) $appointment->time, 0, 5), $clock->practiceZone((int) $request->therapist_id));

        try {
            if (! $this->bookingSendAllowed($request, $templateKey, $phone, CarbonImmutable::instance($start))) {
                return;
            }

            $channel->send(new MessageData(
                to: $phone,
                body: '',
                template: $message->meta,
                context: new MessageContext(MessageContext::BOOKING_REQUEST, (int) $request->id),
            ));
            $sent = true;
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return;
            }

            $this->fail($deferred->getPrevious() ?? $deferred);

            return;
        } catch (MessageDeliveryException $e) {
            // A bad number, a number without WhatsApp, a policy or template refusal: the next try would fail
            // the same way. Fail now, so the therapist hears about it at once instead of after the backoff.
            if ($e->isPermanent()) {
                $guard->blockPhone($request, $e->metaError()?->graphCode !== null ? (string) $e->metaError()->graphCode : null);
                $this->fail($e);

                return;
            }

            throw $e;
        } finally {
            if ($sent) {
                $this->keepBookingClaim($claim, 2592000);
                $guard->recordSent($request, $phone);
            } else {
                $this->forgetBookingClaim($claim);
            }
        }

        // The message is out: an audit failure must not throw, or the retry would send it twice.
        try {
            // Sent by the queue on its own, never by whoever happens to be signed in (spec 21.1).
            $auditLogService->log(
                AuditAction::BookingRequestConfirmationWhatsappSent,
                $request,
                null,
                [],
                ['channel' => 'whatsapp', 'patient_type' => $request->patient_type->value, 'date' => $request->date->toDateString()],
                actorType: AuditActorType::System,
                withoutActor: true,
            );
        } catch (Throwable $e) {
            Log::warning('Booking confirmation WhatsApp audit failed.', ['booking_request_id' => $this->bookingRequestId, 'exception_class' => $e::class]);
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->bookingRequestId, $this->appointmentId);
    }

    /**
     * The confirmation did not go out: the tries ran out, or a permanent refusal failed the job at once.
     * Reported to system errors, then audited and told to the therapist (BookingConfirmationFailureService).
     */
    public function failed(Throwable $failure): void
    {
        try {
            SystemErrorReporter::report('booking.confirmation_whatsapp_failed', 'error', [
                'booking_request_id' => $this->bookingRequestId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ], $failure);
        } catch (Throwable) {
            // Logging must never escape the queue failure boundary.
        }

        try {
            $previous = $failure->getPrevious();

            app(BookingConfirmationFailureService::class)->record(
                $this->bookingRequestId,
                BookingConfirmationFailureService::STAGE_SEND,
                $previous instanceof MetaWhatsAppApiException && $previous->graphCode !== null ? (string) $previous->graphCode : null,
            );
        } catch (Throwable $e) {
            Log::warning('Booking confirmation failure could not be recorded.', ['booking_request_id' => $this->bookingRequestId, 'exception_class' => $e::class]);
        }
    }
}
