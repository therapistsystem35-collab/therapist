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
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use Carbon\CarbonImmutable;

/**
 * The five booking templates. Like the reminder, each has an English half and an Arabic half, so one
 * approved template reads in the patient's language. Body order per half: name, date, time, therapist,
 * then place and address (accepted, changed), file number (accepted) or reason (rejected). Buttons: the map (accepted, changed)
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
        $therapistName = $therapist !== null ? TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist) : '';
        $day = CarbonImmutable::parse($date);
        $clock = CarbonImmutable::createFromFormat('H:i', $time);

        $english = [$name, $day->format('M j, Y'), $clock->format('g:i A'), $therapistName];
        $arabic = [$name, LevantineArabicDate::date($day), LevantineArabicDate::time($clock), $therapistName];
        $fallbacksEn = ['Patient', 'soon', 'soon', 'Therapist'];
        $fallbacksAr = ['Patient', 'قريباً', 'قريباً', 'Therapist'];

        if ($kind->showsPlace()) {
            array_push($english, (string) $location?->name, (string) $location?->address);
            array_push($arabic, (string) $location?->name, (string) $location?->address);
            array_push($fallbacksEn, 'Clinic', 'Clinic location');
            array_push($fallbacksAr, 'العيادة', 'موقع العيادة');
        }

        // With the file number the patient books as returning next time.
        if ($kind === BookingPatientMessage::Accepted) {
            $patient = $appointment?->patient_id !== null ? $appointment->patient()->withTrashed()->first() : $request->patient;
            $english[] = $arabic[] = (string) $patient?->file_no;
            $fallbacksEn[] = 'Ask the clinic';
            $fallbacksAr[] = 'اسأل العيادة';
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
