<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\DTO\AppointmentWhatsAppMessage as Message;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\UnicodeIsolate;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Support\ClinicLocationLinkResolver;
use Carbon\Carbon;

/**
 * Builds the appointment reminder and the booking confirmation, which share one layout: an
 * English half, an Arabic half with Levantine months, the address text (the map is button 0 on
 * the clinic layout) and the button codes.
 *
 * The contact phone is the location phone, then the therapist's phone (spec decision). The
 * contact button itself opens the therapist's WhatsApp first (see the contact link).
 */
final class AppointmentWhatsAppMessageBuilder
{
    private const string FALLBACK_LOCATION_EN = 'Clinic location';

    private const string FALLBACK_LOCATION_AR = 'موقع العيادة';

    private const string FALLBACK_PHONE_EN = 'Contact your clinic';

    private const string FALLBACK_PHONE_AR = 'تواصل مع عيادتك';

    public function __construct(
        private readonly WhatsAppVariableSanitizer $sanitizer,
        private readonly AppointmentLinkCodeService $linkCodes,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    /**
     * @param  TherapistLocation|null  $location  the clinic the message is about. For a private
     *                                            session it only feeds the contact link fallback.
     */
    public function build(
        AppointmentSchedule $appointment,
        ?TherapistLocation $location,
        string $recipientName,
        WhatsAppTemplate $template,
    ): Message {
        $clinicLayout = $template !== WhatsAppTemplate::AppointmentReminderPrivate;
        $therapistName = TherapistProfilePresenter::reminderDisplayName(
            $appointment->therapist?->therapistProfile,
            $appointment->therapist,
        );
        $therapistName = $therapistName !== '' ? $therapistName : 'Therapist';
        $time = Carbon::parse((string) $appointment->time);
        $phone = $this->contactPhone($clinicLayout ? $location : null, $appointment);

        $common = $this->sanitizer->sanitize([
            $recipientName,
            $appointment->date?->format('M j, Y') ?? '',
            $time->format('g:i A'),
            $therapistName,
        ], ['Patient', 'soon', 'soon', 'Therapist'], maxLength: null);

        return new Message(
            $this->metaMessage($appointment, $location, $template, $clinicLayout, array_values($common), $time, $phone),
            $clinicLayout
                ? [...self::clinicSlots(), ...self::clinicSlots()]
                : [...self::privateSlots(), ...self::privateSlots()],
        );
    }

    /**
     * @param  list<string>  $common  sanitized name, date, time and therapist, as both halves show them
     */
    private function metaMessage(
        AppointmentSchedule $appointment,
        ?TherapistLocation $location,
        WhatsAppTemplate $template,
        bool $clinicLayout,
        array $common,
        Carbon $time,
        string $phone,
    ): WhatsAppTemplateMessage {
        $address = trim((string) ($location?->address ?? ''));
        $dateAr = $appointment->date !== null ? LevantineArabicDate::date($appointment->date) : '';

        [$name, $date, $clock, $therapist] = $common;
        $english = [$name, $date, $clock, $therapist];
        $arabic = [$name, $dateAr, LevantineArabicDate::time($time), $therapist];
        $fallbacksEn = ['Patient', 'soon', 'soon', 'Therapist'];
        $fallbacksAr = ['Patient', 'قريباً', 'قريباً', 'Therapist'];

        if ($clinicLayout) {
            array_push($english, $address, $phone);
            array_push($arabic, $address, $phone);
            array_push($fallbacksEn, self::FALLBACK_LOCATION_EN, self::FALLBACK_PHONE_EN);
            array_push($fallbacksAr, self::FALLBACK_LOCATION_AR, self::FALLBACK_PHONE_AR);
        } else {
            $english[] = $phone;
            $arabic[] = $phone;
            $fallbacksEn[] = self::FALLBACK_PHONE_EN;
            $fallbacksAr[] = self::FALLBACK_PHONE_AR;
        }

        // A fallback phone text is English; the Arabic half gets the Arabic one. Every Arabic half
        // value is isolated, so a Latin address or a +961 phone keeps its order in the RTL text.
        $arabic = array_map(
            static fn (string $value): string => UnicodeIsolate::wrap($value === self::FALLBACK_PHONE_EN ? self::FALLBACK_PHONE_AR : $value),
            $arabic,
        );

        $body = array_values($this->sanitizer->sanitize(
            [...$english, ...$arabic],
            [...$fallbacksEn, ...$fallbacksAr],
        ));

        $contactCode = $this->linkCodes->codeFor($appointment, AppointmentLinkPurpose::Contact, $location);
        $buttons = $clinicLayout
            ? [0 => $this->linkCodes->codeFor($appointment, AppointmentLinkPurpose::Map, $location), 1 => $contactCode]
            : [0 => $contactCode];

        return new WhatsAppTemplateMessage($template, WhatsAppTemplate::LANGUAGE, $body, $buttons);
    }

    private function contactPhone(?TherapistLocation $location, AppointmentSchedule $appointment): string
    {
        $locationPhone = trim((string) ($location?->phone ?? ''));

        if ($locationPhone !== '') {
            return $this->phoneFormatter->format($locationPhone);
        }

        $therapistPhone = trim((string) ($appointment->therapist?->phone ?? ''));

        if ($therapistPhone !== '') {
            return $this->phoneFormatter->format($therapistPhone);
        }

        return self::FALLBACK_PHONE_EN;
    }

    /**
     * @return list<string>
     */
    private static function clinicSlots(): array
    {
        return [Message::SLOT_NAME, Message::SLOT_DATE, Message::SLOT_TIME, Message::SLOT_THERAPIST, Message::SLOT_LOCATION, Message::SLOT_PHONE];
    }

    /**
     * @return list<string>
     */
    private static function privateSlots(): array
    {
        return [Message::SLOT_NAME, Message::SLOT_DATE, Message::SLOT_TIME, Message::SLOT_THERAPIST, Message::SLOT_PHONE];
    }
}
