<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Users\Models\User;

if (! function_exists('bookingEditAppointment')) {
    /**
     * The therapist edits an appointment the way the edit modal does: every field sent, the patient
     * included (ManagesAppointmentBooking always sends updatePatient: true). Only $changes differ.
     *
     * @param  array{date?: string, time?: string, duration?: int, therapistLocationId?: ?int, locationType?: string, patientId?: ?int, guestPatientName?: ?string}  $changes
     */
    function bookingEditAppointment(User $therapist, AppointmentSchedule $appointment, array $changes = []): AppointmentSchedule
    {
        $appointment->refresh();
        $patientId = array_key_exists('patientId', $changes) ? $changes['patientId'] : ($appointment->patient_id !== null ? (int) $appointment->patient_id : null);

        return app(AppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: (int) $appointment->id,
            date: $changes['date'] ?? $appointment->date->toDateString(),
            time: $changes['time'] ?? (string) $appointment->time,
            duration: $changes['duration'] ?? (int) $appointment->duration,
            type: $appointment->type,
            injuryId: null,
            notes: $appointment->notes,
            locationType: AppointmentLocationType::from($changes['locationType'] ?? $appointment->location_type->value),
            therapistLocationId: array_key_exists('therapistLocationId', $changes) ? $changes['therapistLocationId'] : ($appointment->therapist_location_id !== null ? (int) $appointment->therapist_location_id : null),
            updatePatient: true,
            patientId: $patientId,
            guestPatientName: $patientId === null ? ($changes['guestPatientName'] ?? 'Walk in') : null,
        ), (int) $therapist->id);
    }
}
