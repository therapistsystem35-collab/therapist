<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Settings\Services\AdminSettingService;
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
 * Meta only: there is no Twilio template for it, so with WHATSAPP_PROVIDER=twilio it does
 * nothing (the log channel still logs it on staging). The admin WhatsApp switch applies, like
 * reminders. Dispatched after commit, so a rolled back accept sends nothing.
 */
final class SendBookingConfirmedWhatsAppJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $appointmentId,
    ) {}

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
        if (! WhatsAppProvider::isMeta() && config('services.message_channel') !== 'log') {
            Log::info('Booking confirmation WhatsApp skipped: only sent with WHATSAPP_PROVIDER=meta.', ['booking_request_id' => $this->bookingRequestId]);

            return;
        }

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

        $name = trim((string) ($request->full_name ?? ''));
        $location = $appointment->therapistLocation ?? $request->therapistLocation;
        $message = $builder->build($appointment, $location, $name !== '' ? $name : 'Patient', WhatsAppTemplate::BookingConfirmed);

        $channel->send(new MessageData(
            to: $phone,
            body: '',
            variables: $message->variables,
            template: $message->meta,
            context: new MessageContext(MessageContext::BOOKING_REQUEST, (int) $request->id),
        ));

        // The message is out: an audit failure must not throw, or the retry would send it twice.
        try {
            $auditLogService->log(
                'booking_request.confirmation_whatsapp_sent',
                $request,
                null,
                [],
                ['channel' => 'whatsapp', 'patient_type' => $request->patient_type->value, 'date' => $request->date->toDateString()],
            );
        } catch (Throwable $e) {
            Log::warning('Booking confirmation WhatsApp audit failed.', ['booking_request_id' => $this->bookingRequestId, 'exception_class' => $e::class]);
        }
    }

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
    }
}
