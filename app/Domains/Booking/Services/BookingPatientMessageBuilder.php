<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\UnicodeIsolate;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * The five booking templates. Like the reminder, each has an English half and an Arabic half, so one
 * approved template reads in the patient's language. Body order per half: name, date, time, therapist,
 * then place and address (accepted, changed) or reason (rejected). Never the file number or the booking code
 * (HUS-90): the patient finds the code in the portal. Buttons: the map (accepted, changed)
 * and the patient's manage link (all). No medical or intake data.
 */
final class BookingPatientMessageBuilder
{
    public function __construct(
        private readonly WhatsAppVariableSanitizer $sanitizer,
        private readonly AppointmentLinkCodeService $linkCodes,
        private readonly BookingTokenService $tokens,
    ) {}

    public function build(
        BookingPatientMessage $kind,
        BookingRequest $request,
        ?AppointmentSchedule $appointment,
        ?TherapistLocation $location,
        string $name,
        string $date,
        string $time,
    ): WhatsAppTemplateMessage {
        $therapist = $request->therapist;
        // "Dr." in the English half, "د." in the Arabic half (HUS-173).
        $therapistEn = $therapist !== null ? BookingTherapistName::forLocale($therapist, 'en') : '';
        $therapistAr = $therapist !== null ? BookingTherapistName::forLocale($therapist, 'ar') : '';
        $day = CarbonImmutable::parse($date);
        $clock = CarbonImmutable::createFromFormat('H:i', $time);

        if ($kind === BookingPatientMessage::TimeProposed) {
            return $this->timeProposed($request, $therapistEn, $therapistAr, $day, $clock);
        }

        $english = [$name, $day->format('M j, Y'), $clock->format('g:i A'), $therapistEn];
        $arabic = [$name, LevantineArabicDate::date($day), LevantineArabicDate::time($clock), $therapistAr];
        $fallbacksEn = ['Patient', 'soon', 'soon', 'Therapist'];
        $fallbacksAr = ['Patient', 'قريباً', 'قريباً', 'Therapist'];

        if ($kind->showsPlace()) {
            array_push($english, (string) $location?->name, (string) $location?->address);
            array_push($arabic, (string) $location?->name, (string) $location?->address);
            array_push($fallbacksEn, 'Clinic', 'Clinic location');
            array_push($fallbacksAr, 'العيادة', 'موقع العيادة');
        }

        if ($kind === BookingPatientMessage::Rejected) {
            [$reasonEn, $reasonAr] = $this->reason((string) $request->reject_reason);
            $english[] = $reasonEn;
            $arabic[] = $reasonAr;
            $fallbacksEn[] = 'Please contact the clinic';
            $fallbacksAr[] = 'يرجى التواصل مع العيادة';
        }

        $body = array_values($this->sanitizer->sanitize(
            [...$english, ...array_map(static fn (string $value): string => UnicodeIsolate::wrap($value), $arabic)],
            [...$fallbacksEn, ...$fallbacksAr],
        ));

        $manage = $this->tokens->forRequest((string) $request->uuid);
        $buttons = $kind->showsPlace() && $appointment !== null
            ? [0 => $this->linkCodes->codeFor($appointment, AppointmentLinkPurpose::Map, $location), 1 => $manage]
            : [0 => $manage];

        return new WhatsAppTemplateMessage($kind->template(), WhatsAppTemplate::LANGUAGE, $body, $buttons);
    }

    /**
     * Therapist, the time asked for, the time proposed ($day and $clock), per half.
     */
    private function timeProposed(BookingRequest $request, string $therapistEn, string $therapistAr, CarbonImmutable $day, CarbonImmutable $clock): WhatsAppTemplateMessage
    {
        $askedDay = CarbonImmutable::parse($request->date->toDateString());
        $askedClock = CarbonImmutable::createFromFormat('H:i', substr((string) $request->start_time, 0, 5));
        $english = static fn (CarbonImmutable $d, CarbonImmutable $t): string => $d->format('M j, Y').', '.$t->format('g:i A');
        $arabic = static fn (CarbonImmutable $d, CarbonImmutable $t): string => LevantineArabicDate::date($d).' '.LevantineArabicDate::time($t);

        $body = array_values($this->sanitizer->sanitize(
            [
                $therapistEn, $english($askedDay, $askedClock), $english($day, $clock),
                ...array_map(static fn (string $value): string => UnicodeIsolate::wrap($value), [$therapistAr, $arabic($askedDay, $askedClock), $arabic($day, $clock)]),
            ],
            ['Therapist', 'your time', 'another time', 'Therapist', 'موعدك', 'موعد آخر'],
        ));

        return new WhatsAppTemplateMessage(BookingPatientMessage::TimeProposed->template(), WhatsAppTemplate::LANGUAGE, $body, [0 => $this->tokens->forRequest((string) $request->uuid)]);
    }

    /**
     * The therapist's own words stay in the clinic's records, so "other" asks the patient to call.
     *
     * @return array{0: string, 1: string}
     */
    private function reason(string $stored): array
    {
        $reason = match ($stored) {
            BookingRejectReason::TimeUnavailable->label(), BookingRejectReason::TimeUnavailable->value => BookingRejectReason::TimeUnavailable,
            BookingRejectReason::NotTakingNew->label(), BookingRejectReason::NotTakingNew->value => BookingRejectReason::NotTakingNew,
            default => BookingRejectReason::ContactClinic,
        };

        return match ($reason) {
            BookingRejectReason::TimeUnavailable => ['Time no longer available', 'الموعد لم يعد متاحاً'],
            BookingRejectReason::NotTakingNew => ['Not taking new patients right now', 'لا نستقبل مرضى جدداً حالياً'],
            default => ['Please contact the clinic', 'يرجى التواصل مع العيادة'],
        };
    }
}
