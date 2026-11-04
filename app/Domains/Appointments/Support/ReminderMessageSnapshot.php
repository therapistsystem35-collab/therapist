<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;

/**
 * Who a reminder is from and what it is about, as the appointment stands: therapist, practice,
 * patient, file number, date, time and place. Stored plain on the reminder log row so the admin
 * can search it, and so it still reads right after the appointment changes.
 */
final class ReminderMessageSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function of(AppointmentSchedule $appointment, ?TherapistLocation $location): array
    {
        $therapist = $appointment->therapist;
        $patient = $appointment->patient;
        $clinic = $appointment->location_type === AppointmentLocationType::Clinic;
        $address = trim((string) ($location?->address ?? ''));
        $locationName = trim((string) ($location?->name ?? ''));
        $therapistName = TherapistProfilePresenter::reminderDisplayName($therapist?->therapistProfile, $therapist);

        return [
            'appointment_schedule_id' => (int) $appointment->id,
            'therapist_id' => $appointment->therapist_id !== null ? (int) $appointment->therapist_id : null,
            'therapist_name' => $therapistName !== '' ? $therapistName : trim((string) $therapist?->fullName()),
            'practice_name' => $clinic && $locationName !== '' ? $locationName : null,
            'patient_id' => $patient?->id !== null ? (int) $patient->id : null,
            'patient_name' => $patient !== null ? trim($patient->fullName()) : null,
            'patient_file_no' => $patient?->file_no,
            'appointment_date' => $appointment->date?->toDateString(),
            'appointment_time' => $appointment->time !== null ? substr((string) $appointment->time, 0, 8) : null,
            'appointment_timezone' => $appointment->timezone,
            'location_type' => $appointment->location_type->value,
            'therapist_location_id' => $clinic ? $location?->id : null,
            'location_label' => $clinic ? ($address !== '' ? $address : ($locationName !== '' ? $locationName : null)) : null,
        ];
    }
}
