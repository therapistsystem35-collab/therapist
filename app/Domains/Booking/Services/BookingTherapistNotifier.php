<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingMessageText;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * What the therapist hears about a booking (spec 5.5, 12.1.3, 12.1.4): an email when
 * `booking_settings.notify_email` is on, and an in-app notification always. System notices use the
 * therapist's own id as sender and recipient (decision 11). Emails are queued Mailables and carry no
 * phone, intake or other identity data. They are built in the application locale: neither `users` nor `therapist_profiles` stores a language
 * preference, so there is nothing per therapist to read (review decision 2). Add a column there and read it in announce().
 *
 * Failures here never touch the booking: the in-app notice is written first, the email is queued, and
 * a mail outage lands in failed_jobs (edge 30).
 */
final class BookingTherapistNotifier
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly IBookingSettingsRepository $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function requestReceived(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_REQUEST, 'request', true);
    }

    public function bookedDirectly(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CONFIRMED, 'confirmed', true);
    }

    public function appointmentCancelledByPatient(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CANCELLED, 'cancelled', true);
    }

    /**
     * The link stopped taking requests because 30 or more are waiting (spec 15.2, edge 33). In-app only, and
     * at most once every 6 hours per therapist, so a busy link does not bury the inbox.
     */
    public function linkPaused(int $therapistId): void
    {
        if (! Cache::add('booking:link-paused-notified:'.$therapistId, true, 6 * 3600)) {
            return;
        }

        $this->notifications->create(new CreateNotificationData(
            type: SystemNotificationType::BOOKING_LINK_PAUSED,
            toUserId: $therapistId,
            fromUserId: $therapistId,
            title: 'Your booking link is paused',
            message: 'Thirty or more booking requests are waiting, so new requests are paused. Answer some in Booking requests on your Appointments page and the link opens again.',
            metadata: null,
        ));
    }

    /**
     * A patient cancelled a request that was still waiting: in-app only (spec 12.1).
     */
    public function requestCancelledByPatient(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CANCELLED, 'cancelled', false);
    }

    /**
     * A WhatsApp message to the patient failed for good (edge 29): the booking stands, the therapist is
     * told to contact the patient.
     */
    public function patientMessageFailed(int $requestId): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null) {
            return;
        }

        [$name, $date, $time] = $this->facts($request);

        $this->notify(
            (int) $request->therapist_id,
            SystemNotificationType::BOOKING_MESSAGE_FAILED,
            'Booking message not sent',
            "We could not send the WhatsApp message to {$name} about the booking on {$date} at {$time}. The booking is not affected. Please contact the patient yourself.",
            $request,
        );
    }

    private function announce(int $requestId, SystemNotificationType $type, string $kind, bool $email): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null) {
            return;
        }

        [$name, $date, $time, $location] = $this->facts($request);
        $locale = BookingMessageText::normalizeLocale(config('app.locale'));

        $line = __("booking_mail.{$kind}.line", ['patient' => $name, 'date' => $date, 'time' => $time, 'location' => $location], $locale);

        $this->notify((int) $request->therapist_id, $type, __("booking_mail.{$kind}.subject", ['patient' => $name, 'date' => $date, 'time' => $time], $locale), $line, $request);

        if ($email) {
            $this->email($request, $kind, $locale);
        }
    }

    private function email(BookingRequest $request, string $kind, string $locale): void
    {
        $therapist = $request->therapist;

        // The toggle only affects therapist emails (spec 5.5.4). Patient messages never read it.
        if ($therapist === null || trim((string) $therapist->email) === '' || ! (bool) ($this->settings->findForTherapist((int) $request->therapist_id)?->notify_email ?? true)) {
            return;
        }

        [$name, $date, $time, $location] = $this->facts($request);

        $mail = match ($kind) {
            'request' => BookingRequestMail::class,
            'cancelled' => BookingCancelledByPatientMail::class,
            default => BookingConfirmedMail::class,
        };

        /** @var Mailable $mailable */
        $mailable = new $mail(
            therapistName: (string) $therapist->fullName(),
            patientName: $name,
            dateLabel: $date,
            timeLabel: $time,
            durationMin: (int) $request->duration_min,
            locationName: $location,
            returning: $request->patient_type->value === 'returning',
            // One button to the Appointments page: the pending sheet for requests, the calendar otherwise.
            buttonUrl: route('filament.physio.pages.appointments'),
            locale: $locale,
        );

        Mail::to((string) $therapist->email)->queue($mailable);
    }

    private function notify(int $therapistId, SystemNotificationType $type, string $title, string $message, BookingRequest $request): void
    {
        $this->notifications->create(new CreateNotificationData(
            type: $type,
            toUserId: $therapistId,
            fromUserId: $therapistId,
            title: $title,
            message: $message,
            metadata: ['booking_request_id' => (int) $request->id],
        ));
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string} patient name, date, time, location name
     */
    private function facts(BookingRequest $request): array
    {
        $name = $request->patient !== null ? (string) $request->patient->user?->fullName() : (string) $request->full_name;
        $time = CarbonImmutable::createFromFormat('H:i', substr((string) $request->start_time, 0, 5));

        return [
            trim($name) !== '' ? trim($name) : 'A patient',
            $request->date->format('D, M j'),
            $time->format('g:i A'),
            (string) ($request->therapistLocation?->name ?? ''),
        ];
    }
}
