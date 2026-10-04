<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use App\Domains\Booking\Exceptions\BookingMessageNotConfiguredException;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingMessageText;
use Carbon\CarbonImmutable;

/**
 * The WhatsApp messages a patient gets about a booking (spec 12.1, 12.2). Everything goes through
 * IMessageChannel and WhatsAppVariableSanitizer. Run from SendBookingPatientMessageJob, so after
 * commit, with retries, and a final failure lands in failed_jobs.
 *
 * The three templates and their variables (the wording belongs to the approved Meta template):
 *   booking_request_received and booking_accepted: 1 first name, 2 date, 3 time, 4 therapist,
 *     5 location, 6 manage link.
 *   booking_rejected: 1 first name, 2 date, 3 time, 4 therapist, 5 reason, 6 clinic phone.
 */
final class BookingPatientMessageService
{
    public const string RECEIVED = 'request_received';

    public const string CONFIRMED = 'confirmed';

    public const string REJECTED = 'rejected';

    /** Reasons the system gives when nobody typed one (spec 12.1). */
    public const string REASON_EXPIRED = "The clinic couldn't confirm in time. Please book another time.";

    public const string REASON_VOID = "The clinic isn't accepting online bookings right now.";

    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly IMessageChannel $channel,
        private readonly WhatsAppVariableSanitizer $sanitizer,
        private readonly BookingTokenService $tokens,
        private readonly AppointmentReminderService $reminders,
        private readonly BookingPublicPageService $pages,
    ) {}

    /**
     * @param  string|null  $reason  for REJECTED: the text to show. Null means the stored reject reason.
     */
    public function deliver(string $type, int $requestId, ?string $reason = null): void
    {
        $request = $this->requests->findById($requestId);

        // A purged request has no phone number any more (spec 15.4.6): there is nobody to message.
        if ($request === null || $request->phone_e164 === null) {
            return;
        }

        match ($type) {
            self::RECEIVED => $this->sendTemplate('received', $request, $this->receivedVariables($request)),
            self::REJECTED => $this->sendTemplate('rejected', $request, $this->rejectedVariables($request, $reason)),
            self::CONFIRMED => $this->deliverConfirmation($request),
            default => null,
        };
    }

    /**
     * Spec 12.2: when the appointment is confirmed, the reminder window decides what the patient gets.
     * Reminder send time in the future: the confirmation now, the reminder later as usual. Now or already
     * past (inside the window): only the reminder, sent right away and marked sent, so no second one.
     * Reminders that would not send at all: the confirmation only.
     */
    private function deliverConfirmation(BookingRequest $request): void
    {
        $appointment = $request->appointmentSchedule;

        if ($appointment === null) {
            return;
        }

        $sendAt = $this->reminders->reminderSendTime($appointment);

        if ($sendAt !== null && $sendAt->lte(CarbonImmutable::now()) && $this->reminders->sendNowAndMarkSent((int) $appointment->id)) {
            return;
        }

        $this->sendTemplate('accepted', $request, $this->receivedVariables($request));
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function sendTemplate(string $template, BookingRequest $request, array $variables): void
    {
        $locale = BookingMessageText::normalizeLocale($request->locale);
        $sid = $this->sid($template, $locale);

        if ($sid === null && config('services.message_channel') !== 'log') {
            throw new BookingMessageNotConfiguredException("No WhatsApp template is configured for booking message '{$template}'.");
        }

        $this->channel->send(new MessageData(
            to: 'whatsapp:'.$request->phone_e164,
            body: '',
            variables: $this->sanitizer->sanitize($variables, [
                '1' => 'Patient', '2' => 'soon', '3' => 'soon', '4' => 'Therapist', '5' => 'Clinic', '6' => 'Contact your clinic',
            ]),
            contentSid: $sid,
        ));
    }

    /**
     * The language's template, else the other language's, so a half configured deploy still sends.
     */
    private function sid(string $template, string $locale): ?string
    {
        $key = $template === 'received' ? 'request_received' : $template;

        foreach ([$locale, $locale === 'ar' ? 'en' : 'ar'] as $try) {
            $sid = trim((string) config("services.twilio.whatsapp_booking_{$key}_template_{$try}"));

            if ($sid !== '') {
                return $sid;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function receivedVariables(BookingRequest $request): array
    {
        $location = $request->therapistLocation;
        $line = trim((string) ($location?->name ?? ''));
        $address = trim((string) ($location?->address ?? ''));

        return [
            '1' => $this->firstName($request),
            '2' => $request->date->format('D, M j'),
            '3' => CarbonImmutable::createFromFormat('H:i', substr((string) $request->start_time, 0, 5))->format('g:i A'),
            '4' => $request->therapist !== null ? \App\Domains\Booking\Support\BookingTherapistName::for($request->therapist) : '',
            '5' => $address !== '' ? "{$line}, {$address}" : $line,
            '6' => url('/booking/'.$this->tokens->forRequest((string) $request->uuid)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function rejectedVariables(BookingRequest $request, ?string $reason): array
    {
        $variables = $this->receivedVariables($request);
        $therapist = $request->therapist;

        $variables['5'] = (string) ($reason ?? $request->reject_reason);
        $variables['6'] = $therapist !== null ? $this->pages->clinicPhone($therapist, $request->therapistLocation) : '';

        return $variables;
    }

    private function patientName(BookingRequest $request): string
    {
        $name = $request->patient !== null ? (string) $request->patient->user?->fullName() : (string) $request->full_name;

        return trim($name);
    }

    private function firstName(BookingRequest $request): string
    {
        $parts = preg_split('/\s+/u', $this->patientName($request), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return (string) ($parts[0] ?? '');
    }
}
