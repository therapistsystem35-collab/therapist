<?php

declare(strict_types=1);

namespace App\Core\Spa;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Support\PhoneDisplayFormatter;

/**
 * View payload for the shared appointment detail overlay.
 *
 * The overlay renders entirely client-side from this array so opening it
 * costs no extra round-trip; it is shipped with the data that already
 * renders the calendar events / appointment chain.
 */
final class AppointmentDetailPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function fromModel(
        AppointmentSchedule $appointment,
        ?string $patientName = null,
        ?string $patientPhone = null,
        ?string $currentPracticeTimezone = null,
        ?string $onlineBookedAt = null,
        ?string $onlinePatientType = null,
    ): array {
        $timeHHMM = substr((string) $appointment->time, 0, 5);
        $clock = AppointmentBookingComposer::fieldsFromTime24($timeHHMM);
        $phone = $patientPhone ?? $appointment->patient?->user?->phone;
        $patientId = $appointment->patient_id !== null ? (int) $appointment->patient_id : null;
        $isGuest = filled($appointment->guest_patient_name);
        $displayName = self::displayName($appointment, $patientName);
        $appointmentClock = app(AppointmentClock::class);
        $capturedTimezone = $appointmentClock->displayZoneFor($appointment);
        $practiceTimezone = $currentPracticeTimezone ?? $appointmentClock->practiceZone((int) $appointment->therapist_id);
        $timezoneFriendlyName = TherapistTimezone::localizedLabel($capturedTimezone);
        $timezoneMismatchNote = $capturedTimezone !== $practiceTimezone
            ? __('physio.appointment_detail.timezone_mismatch_note', [
                'booked' => $timezoneFriendlyName,
                'current' => TherapistTimezone::localizedLabel($practiceTimezone),
            ])
            : null;

        return [
            'id' => (int) $appointment->id,
            'editId' => EncryptedId::encode((int) $appointment->id),
            'patientName' => $displayName,
            'patientId' => $patientId ?? 0,
            'isGuest' => $isGuest,
            'injuryId' => $appointment->injury_id !== null ? (int) $appointment->injury_id : 0,
            'date' => $appointment->date->format('Y-m-d'),
            'dateLabel' => $appointment->date->format('D, M d'),
            'timeHour' => $clock['hour'],
            'timeMinute' => $clock['minute'],
            'timePeriod' => $clock['period'],
            'timeLabel' => TherapistTimezone::formatTime($appointment),
            'timezoneAbbreviation' => TherapistTimezone::abbreviationForAppointment($appointment),
            'timezoneLabel' => TherapistTimezone::caption($appointment),
            'timezoneIana' => $capturedTimezone,
            'timezoneFriendlyName' => $timezoneFriendlyName,
            'timezoneMismatchNote' => $timezoneMismatchNote,
            'durationMinutes' => (int) $appointment->duration,
            'type' => $appointment->type->value,
            'typeLabel' => $appointment->type->label(),
            'typeClass' => self::typeClass($appointment->type),
            'locationType' => $appointment->location_type->value,
            'therapistLocationId' => $appointment->therapist_location_id !== null
                ? (string) $appointment->therapist_location_id
                : '',
            'locationLabel' => self::locationLabel($appointment),
            'isPrivateLocation' => $appointment->location_type === AppointmentLocationType::Private,
            'isOnlineBooked' => $appointment->source === AppointmentSource::OnlineBooking,
            'onlineBookedAt' => $appointment->source === AppointmentSource::OnlineBooking ? $onlineBookedAt : null,
            'onlinePatientType' => $appointment->source === AppointmentSource::OnlineBooking ? $onlinePatientType : null,
            'statusValue' => $appointment->status->value,
            'displayStatusValue' => $appointment->displayStatusValue(),
            'statusLabel' => $appointment->displayStatusLabel(),
            'canRevertToScheduled' => ! $appointmentClock->endAt($appointment, $practiceTimezone)->isPast(),
            // Completed and Missed are only offered once the appointment has started (Cancelled always is).
            'hasStarted' => ! $appointmentClock->startAt($appointment, $practiceTimezone)->isFuture(),
            'remindersEnabled' => $appointment->patient_id === null
                || (bool) ($appointment->patient?->appointment_reminders_enabled ?? true),
            'phone' => $phone,
            'phoneDisplay' => filled($phone)
                ? app(PhoneDisplayFormatter::class)->format($phone)
                : null,
            'notes' => $appointment->notes ?? '',
            'patientUrl' => ($patientId !== null && ! $isGuest)
                ? '/physio-dashboard/patients/profile?'.http_build_query([
                    'patient_id' => EncryptedId::encode($patientId),
                ])
                : null,
        ];
    }

    private static function displayName(AppointmentSchedule $appointment, ?string $patientName): string
    {
        if (filled($appointment->guest_patient_name)) {
            return trim((string) $appointment->guest_patient_name);
        }

        if ($patientName !== null && trim($patientName) !== '') {
            return trim($patientName);
        }

        $user = $appointment->patient?->user;

        return trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));
    }

    private static function typeClass(AppointmentType $type): string
    {
        return match ($type) {
            AppointmentType::Initial => 'initial',
            AppointmentType::FollowUp => 'follow-up',
            AppointmentType::ReAssessment => 're-assessment',
            AppointmentType::Discharge => 'discharge',
        };
    }

    private static function locationLabel(AppointmentSchedule $appointment): string
    {
        if ($appointment->location_type === AppointmentLocationType::Private) {
            return $appointment->location_type->label();
        }

        // Historical display: a soft-deleted location must still resolve, so
        // the name of a clinic a past visit happened at never goes blank.
        // The plain relation is scoped away from trashed rows, so fall back
        // to an explicit withTrashed() lookup when it was not eager-loaded
        // (the repository already eager-loads it withTrashed for list views).
        $location = $appointment->relationLoaded('therapistLocation')
            ? $appointment->getRelation('therapistLocation')
            : null;

        // Soft-deleted clinics are excluded from the default relation. If the
        // relation was eager-loaded without withTrashed(), it is null even
        // though the historical name must still display.
        if ($location === null && $appointment->therapist_location_id !== null) {
            $location = $appointment->therapistLocation()->withTrashed()->first();
        }

        $locationName = trim((string) ($location?->name ?? ''));

        return $locationName !== '' ? $locationName : $appointment->location_type->label();
    }
}
