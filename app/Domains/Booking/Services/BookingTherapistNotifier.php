<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Mail\BookingChangedByPatientMail;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Support\BookingKnownState;
use App\Domains\Booking\Support\BookingMessageText;
use App\Domains\Notifications\DTO\CreateNotificationData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * What the therapist hears about a booking (spec 5.5, 12.1.3, 12.1.4): an email when
 * `booking_settings.notify_email` is on, and an in-app notification always. System notices use the
 * therapist's own id as sender and recipient (decision 11). Emails are queued Mailables and carry no
 * phone, file number or other identity data. They are built in the therapist's own language: `users.locale`, written when
 * the therapist switches language in the panel (v1.8). A therapist who never switched has none and the
 * application locale applies.
 *
 * Failures here never touch the booking: the in-app notice is written first, the email is queued, and
 * a mail outage lands in failed_jobs (edge 30).
 */
final class BookingTherapistNotifier
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly BookingSettingsRepository $settings,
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
        $this->announce($requestId, SystemNotificationType::BOOKING_CANCELLED, 'cancelled', false);
    }

    public function appointmentChangedByPatient(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CONFIRMED, 'changed', false);
    }

    /**
     * The one email after a patient's changes and cancel (in-app was written at once). Only the latest
     * token acts, and a state the therapist already knows sends nothing.
     */
    public function emailFinalChange(int $requestId, string $token): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || $request->therapist_notice_token !== $token) {
            return;
        }

        $current = BookingKnownState::of($this->appointmentOf($request));
        $news = $current !== null && $current !== $request->therapist_known_state;

        if ($news) {
            $locale = BookingMessageText::normalizeLocale($request->therapist?->locale ?? config('app.locale'));
            $this->email($request, $current === BookingKnownState::CANCELLED ? 'cancelled' : 'changed', $locale, $this->facts($request, $locale));
        }

        $request->forceFill(['therapist_notice_token' => null] + ($news ? ['therapist_known_state' => $current] : []))->save();
    }

    /**
     * The link stopped taking new patient requests because `booking.link_pause_at` or more are waiting
     * (spec 15.2, edge 33). In-app only, and at most once every `booking.link_pause_notice_hours` per
     * therapist, so a busy link does not bury the inbox.
     */
    public function linkPaused(int $therapistId): void
    {
        if (! Cache::add('booking:link-paused-notified:'.$therapistId, true, max(1, (int) config('booking.link_pause_notice_hours', 6)) * 3600)) {
            return;
        }

        $locale = BookingMessageText::normalizeLocale(config('app.locale'));

        $this->notifications->create(new CreateNotificationData(
            type: SystemNotificationType::BOOKING_LINK_PAUSED,
            toUserId: $therapistId,
            fromUserId: $therapistId,
            title: __('booking_mail.link_paused.title', [], $locale),
            message: __('booking_mail.link_paused.line', ['count' => BookingLinkPause::threshold()], $locale),
            metadata: null,
        ));
    }

    /**
     * A patient cancelled a request that was still waiting: in-app only (spec 12.1).
     */
    public function requestCancelledByPatient(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CANCELLED, 'request_cancelled', false);
    }

    /**
     * booking_confirmed did not reach a new patient whose request was accepted: Meta refused the send for
     * good, the retries ran out, or the webhook reported it failed (Part C, C1). In-app only, with the
     * patient's first name, so the therapist calls them instead.
     */
    public function confirmationNotDelivered(int $requestId): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null) {
            return;
        }

        $locale = BookingMessageText::normalizeLocale(config('app.locale'));

        $this->notify(
            (int) $request->therapist_id,
            SystemNotificationType::BOOKING_CONFIRMATION_FAILED,
            __('booking_mail.confirmation_failed.subject', [], $locale),
            __('booking_mail.confirmation_failed.line', ['name' => $this->firstName($request, $locale)], $locale),
            $request,
        );
    }

    /**
     * A WhatsApp about this booking did not reach the patient. In-app only, so the therapist calls them.
     */
    public function patientMessageNotDelivered(int $requestId): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null) {
            return;
        }

        $locale = BookingMessageText::normalizeLocale(config('app.locale'));

        $this->notify(
            (int) $request->therapist_id,
            SystemNotificationType::BOOKING_CONFIRMATION_FAILED,
            __('booking_mail.message_failed.subject', [], $locale),
            __('booking_mail.message_failed.line', ['name' => $this->firstName($request, $locale)], $locale),
            $request,
        );
    }

    /**
     * A pending request has less than `booking.expiry_nudge_minutes` left (Part C, C2). In-app only. The
     * caller marks the request so this is said once.
     */
    public function requestExpiringSoon(int $requestId): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || $request->expires_at === null) {
            return;
        }

        $locale = BookingMessageText::normalizeLocale(config('app.locale'));
        // expires_at is read in the app zone; the therapist reads it on the practice clock.
        $expires = CarbonImmutable::instance($request->expires_at)->setTimezone((string) ($request->timezone_snapshot ?: config('app.timezone')));

        $this->announce($requestId, SystemNotificationType::BOOKING_REQUEST_EXPIRING, 'expiring', false, [
            'expires' => $locale === 'ar' ? LevantineArabicDate::time($expires) : $expires->format('g:i A'),
        ]);
    }

    /**
     * A pending request closed unanswered (Part C, C2). In-app only, when `booking.notify_expired` is on.
     */
    public function requestExpired(int $requestId): void
    {
        if (! (bool) config('booking.notify_expired', true)) {
            return;
        }

        // Pinned to the default so the therapist's UI language (tl_locale) does not change the stored notice (outbound text does not follow the cookie yet).
        $this->announce($requestId, SystemNotificationType::BOOKING_REQUEST_EXPIRED, 'expired', false, [], PublicLocale::DEFAULT);
    }

    /** The patient confirmed a proposed time: in-app, email if on. */
    public function proposalAccepted(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CONFIRMED, 'proposal_accepted', true);
    }

    public function proposalDeclined(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_CANCELLED, 'proposal_declined', false);
    }

    public function proposalExpired(int $requestId): void
    {
        $this->announce($requestId, SystemNotificationType::BOOKING_REQUEST_EXPIRED, 'proposal_expired', false);
    }

    /**
     * @param  array<string, string>  $extra  more placeholders for the line
     * @param  string|null  $pinnedLocale  fixed locale for this notice; null follows the therapist's language, then the app locale
     */
    private function announce(int $requestId, SystemNotificationType $type, string $kind, bool $email, array $extra = [], ?string $pinnedLocale = null): void
    {
        $request = $this->requests->findById($requestId);

        if ($request === null) {
            return;
        }

        $locale = BookingMessageText::normalizeLocale($pinnedLocale ?? $request->therapist?->locale ?? config('app.locale'));
        $facts = $this->facts($request, $locale);
        [$name, $date, $time, $location] = $facts;

        $line = __("booking_mail.{$kind}.line", ['patient' => $name, 'date' => $date, 'time' => $time, 'location' => $location, ...$extra], $locale);

        $this->notify((int) $request->therapist_id, $type, __("booking_mail.{$kind}.subject", ['patient' => $name, 'date' => $date, 'time' => $time], $locale), $line, $request);

        if ($email) {
            $this->email($request, $kind, $locale, $facts);
        }
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: int, 5: string}  $facts
     */
    private function email(BookingRequest $request, string $kind, string $locale, array $facts): void
    {
        $therapist = $request->therapist;

        // The toggle only affects therapist emails (spec 5.5.4).
        if ($therapist === null || trim((string) $therapist->email) === '' || ! (bool) ($this->settings->findForTherapist((int) $request->therapist_id)?->notify_email ?? true)) {
            return;
        }

        [$name, $date, $time, $location, $duration] = $facts;

        $mail = match ($kind) {
            'request' => BookingRequestMail::class,
            'cancelled' => BookingCancelledByPatientMail::class,
            'changed' => BookingChangedByPatientMail::class,
            default => BookingConfirmedMail::class,
        };

        /** @var Mailable $mailable */
        $mailable = new $mail(
            therapistName: (string) $therapist->fullName(),
            patientName: $name,
            dateLabel: $date,
            timeLabel: $time,
            durationMin: $duration,
            locationName: $location,
            returning: $request->patient_type->value === 'returning',
            // The pending sheet opens over the page for a request (?booking_requests=1); a confirmed or cancelled
            // appointment opens the calendar on its day (?date=), both read by Appointments::mount().
            buttonUrl: $kind === 'request'
                ? route('physio.pages.appointments', ['booking_requests' => 1])
                : route('physio.pages.appointments', ['date' => $facts[5]]),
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
     * Patient, date, time, location and length for the notice. Once the request became an appointment the
     * appointment is the truth: after a reschedule, a new location or length, or another patient on it, the
     * notice names what the calendar shows, not what was first asked for. Arabic uses the Levantine dates of
     * the WhatsApp messages.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: int, 5: string} patient name, date, time, location name, minutes, Y-m-d
     */
    private function facts(BookingRequest $request, string $locale): array
    {
        $appointment = $this->appointmentOf($request);
        [$name] = $this->patientNames($request, $appointment);

        if ($appointment !== null) {
            $date = CarbonImmutable::parse($appointment->date->toDateString());
            $time = substr((string) $appointment->time, 0, 5);
            $locationId = $appointment->therapist_location_id;
            $duration = (int) $appointment->duration;
        } else {
            $date = CarbonImmutable::parse($request->date->toDateString());
            $time = substr((string) $request->start_time, 0, 5);
            $locationId = $request->therapist_location_id;
            $duration = (int) $request->duration_min;
        }

        // withTrashed: a location deleted since still names where the booking was.
        $location = $locationId !== null ? TherapistLocation::withTrashed()->find((int) $locationId) : null;
        $clock = CarbonImmutable::createFromFormat('H:i', $time);

        return [
            $name !== '' ? $name : __('booking_mail.a_patient', [], $locale),
            $locale === 'ar' ? LevantineArabicDate::date($date) : $date->format('D, M j'),
            $locale === 'ar' ? LevantineArabicDate::time($clock) : $clock->format('g:i A'),
            (string) ($location?->name ?? ''),
            $duration,
            $date->toDateString(),
        ];
    }

    private function appointmentOf(BookingRequest $request): ?AppointmentSchedule
    {
        return $request->appointment_schedule_id !== null
            ? AppointmentSchedule::query()->find($request->appointment_schedule_id)
            : null;
    }

    /**
     * The full and the first name of the patient the notice is about: the appointment's patient once there
     * is one (withTrashed: a file removed since still has the name the therapist knows it by), else the
     * request's file or the name typed on the request. Empty strings when there is none.
     *
     * @return array{0: string, 1: string}
     */
    private function patientNames(BookingRequest $request, ?AppointmentSchedule $appointment): array
    {
        if ($appointment !== null) {
            $patient = $appointment->patient_id !== null ? $appointment->patient()->withTrashed()->with('user')->first() : null;
            $user = $patient?->user;
            $full = $patient !== null ? (string) $user?->fullName() : (string) $appointment->guest_patient_name;
        } else {
            $user = $request->patient?->user;
            $full = $user !== null ? $user->fullName() : (string) $request->full_name;
        }

        $full = trim($full);
        $first = trim((string) ($user?->first_name ?? ''));

        return [$full, $first !== '' ? $first : (string) strtok($full, ' ')];
    }

    private function firstName(BookingRequest $request, string $locale): string
    {
        [, $first] = $this->patientNames($request, $this->appointmentOf($request));

        return $first !== '' ? $first : __('booking_mail.the_patient', [], $locale);
    }
}
