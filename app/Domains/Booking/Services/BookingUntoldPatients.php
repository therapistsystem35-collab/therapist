<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingKnownState;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Support\Localization\PublicLocale;
use Carbon\CarbonImmutable;

/**
 * Returning patients whose appointment the therapist moved or cancelled and who have not been told: the
 * system sends them nothing, so the therapist messages them from their own WhatsApp.
 */
final class BookingUntoldPatients
{
    public function __construct(private readonly BookingChangeNotices $notices) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(int $therapistId): array
    {
        $rows = [];

        foreach (BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('patient_type', BookingPatientType::Returning)
            ->whereNotNull('patient_notice_token')
            ->with(['patient.user', 'therapist.therapistProfile'])
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get() as $request) {
            $row = $this->row($request);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** The therapist pressed "Message on WhatsApp": the patient now knows what the calendar says. */
    public function markTold(int $therapistId, int $requestId): bool
    {
        $request = BookingRequest::query()->where('therapist_id', $therapistId)->whereNotNull('patient_notice_token')->find($requestId);

        if ($request === null) {
            return false;
        }

        $current = BookingKnownState::of(AppointmentSchedule::query()->find($request->appointment_schedule_id));
        $request->forceFill(['patient_notice_token' => null] + ($current !== null ? ['patient_known_state' => $current] : []))->save();

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(BookingRequest $request): ?array
    {
        $appointment = AppointmentSchedule::query()->find($request->appointment_schedule_id);
        $current = BookingKnownState::of($appointment);

        if ($current === null || $current === $request->patient_known_state || ! $this->notices->upcoming($request, $current, $request->patient_known_state)) {
            return null;
        }

        $cancelled = $current === BookingKnownState::CANCELLED;
        // A cancel names the time the patient knows; a move names the new one.
        $slot = BookingKnownState::slot($cancelled ? $request->patient_known_state : $current)
            ?? ['date' => $request->date->toDateString(), 'time' => substr((string) $request->start_time, 0, 5), 'locationId' => $request->therapist_location_id !== null ? (int) $request->therapist_location_id : null];
        $patient = $appointment?->patient_id !== null
            ? $appointment->patient()->withTrashed()->with(['user', 'guardianLinks.guardianUser'])->first()
            : $request->patient;
        $name = trim((string) $patient?->user?->fullName());
        $location = $slot['locationId'] !== null ? (string) TherapistLocation::withTrashed()->find($slot['locationId'])?->name : '';
        $date = CarbonImmutable::parse($slot['date']);
        $clock = CarbonImmutable::createFromFormat('H:i', $slot['time']);
        $therapist = $request->therapist;
        // The patient's language is the one they booked in.
        $locale = PublicLocale::normalize($request->locale);
        $text = __('booking.share.'.($cancelled ? 'cancelled' : 'changed'), [
            'name' => $name,
            'therapist' => $therapist !== null ? TherapistProfilePresenter::reminderDisplayName($therapist->therapistProfile, $therapist) : '',
            'date' => $locale === 'ar' ? LevantineArabicDate::date($date) : $date->format('D, M j'),
            'time' => BookingPatientDate::time($slot['time'], $locale),
            'location' => $location,
        ], $locale);
        $shown = app()->getLocale() === 'ar';

        return [
            'id' => (int) $request->id,
            'name' => $name !== '' ? $name : __('booking.physio_calendar.request_patient'),
            'kind' => $cancelled ? 'cancelled' : 'changed',
            'dateLabel' => $shown ? BookingPatientDate::day($date, 'ar') : $date->format('D, M j'),
            'timeLabel' => $shown ? LevantineArabicDate::time($clock) : $clock->format('g:i A'),
            'locationName' => $location,
            'whatsAppUrl' => BookingContactLinks::whatsApp($this->phone($request, $patient), (string) $text),
        ];
    }

    /**
     * The number the booking was made with (for a child, the guardian's). When the appointment was moved
     * to another patient: their own number, else their guardian's.
     */
    private function phone(BookingRequest $request, ?Patient $patient): ?string
    {
        if ($patient === null || (int) $patient->id === (int) $request->patient_id) {
            return $request->phone_e164;
        }

        return $patient->phone ?: $patient->guardianLinks()->active()->oldest('id')->first()?->guardianUser?->phone;
    }
}
