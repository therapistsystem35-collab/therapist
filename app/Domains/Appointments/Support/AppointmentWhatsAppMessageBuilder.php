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
use App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use Carbon\Carbon;

/**
 * Builds the appointment reminder and the booking confirmation, which share one layout.
 *
 * Twilio variables stay byte for byte what reminders sent before Meta: clinic {{5}} is
 * "address — map URL", {{6}} the contact phone. The Meta templates carry the address text only
 * (the map moves to button 0), an Arabic half with Levantine months, and the button codes.
 *
 * The contact phone is the location phone, then the therapist's phone (spec decision, kept from
 * Twilio). The contact button itself opens the therapist's WhatsApp first (see the contact link).
 */
final class AppointmentWhatsAppMessageBuilder
{
    private const string FALLBACK_LOCATION_EN = 'Clinic location';

    private const string FALLBACK_LOCATION_AR = 'موقع العيادة';

    private const string FALLBACK_PHONE_EN = 'Contact your clinic';

    private const string FALLBACK_PHONE_AR = 'تواصل مع عيادتك';

    public function __construct(
        private readonly IClinicLocationLinkResolver $clinicLocationLinkResolver,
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

        $variables = [
            '1' => $recipientName,
            '2' => $appointment->date?->format('M j, Y') ?? '',
            '3' => $time->format('g:i A'),
            '4' => $therapistName,
        ];

        if ($clinicLayout) {
            $variables['5'] = $this->clinicLocationLinkResolver->reminderLocationLine($location);
            $variables['6'] = $phone;
        } else {
            $variables['5'] = $phone;
        }

        $variables = $this->sanitizer->sanitize($variables, [
            '1' => 'Patient',
            '2' => 'soon',
            '3' => 'soon',
            '4' => 'Therapist',
            '5' => $clinicLayout ? self::FALLBACK_LOCATION_EN : self::FALLBACK_PHONE_EN,
            '6' => self::FALLBACK_PHONE_EN,
        ], maxLength: null);

        return new Message(
            $variables,
            $this->metaMessage($appointment, $location, $template, $clinicLayout, $variables, $time, $phone),
            $clinicLayout
                ? [...self::clinicSlots(), ...self::clinicSlots()]
                : [...self::privateSlots(), ...self::privateSlots()],
        );
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function metaMessage(
        AppointmentSchedule $appointment,
        ?TherapistLocation $location,
        WhatsAppTemplate $template,
        bool $clinicLayout,
        array $variables,
        Carbon $time,
        string $phone,
    ): WhatsAppTemplateMessage {
        $address = trim((string) ($location?->address ?? ''));
        $dateAr = $appointment->date !== null ? LevantineArabicDate::date($appointment->date) : '';

        $english = [$variables['1'], $variables['2'], $variables['3'], $variables['4']];
        $arabic = [$variables['1'], $dateAr, LevantineArabicDate::time($time), $variables['4']];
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
