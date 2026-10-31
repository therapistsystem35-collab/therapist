<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AppointmentSchedule
 */
final class PhysioAppointmentDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AppointmentSchedule $appointment */
        $appointment = $this->resource;
        $clock = AppointmentBookingComposer::fieldsFromTime24(substr((string) $appointment->time, 0, 5));
        $appointmentClock = app(IAppointmentClock::class);
        $capturedTimezone = $appointmentClock->displayZoneFor($appointment);
        $practiceTimezone = $appointmentClock->practiceZone((int) $appointment->therapist_id);
        $phone = $appointment->patient?->user?->phone;
        $patientId = $appointment->patient_id !== null ? (int) $appointment->patient_id : null;
        $isGuest = filled($appointment->guest_patient_name);
        $displayName = filled($appointment->guest_patient_name)
            ? trim((string) $appointment->guest_patient_name)
            : trim(collect([
                $appointment->patient?->user?->first_name,
                $appointment->patient?->user?->middle_name,
                $appointment->patient?->user?->last_name,
            ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));

        return [
            'id' => EncryptedId::encode((int) $appointment->id),
            'patient_name' => $displayName !== '' ? $displayName : '—',
            'patient_id' => $patientId !== null ? EncryptedId::encode($patientId) : null,
            'is_guest' => $isGuest,
            'date' => $appointment->date->format('Y-m-d'),
            'date_label' => $appointment->date->format('D, M d'),
            'time' => substr((string) $appointment->time, 0, 5),
            'time_label' => TherapistTimezone::formatTime($appointment),
            'time_hour' => $clock['hour'],
            'time_minute' => $clock['minute'],
            'time_period' => $clock['period'],
            'timezone_label' => TherapistTimezone::caption($appointment),
            'timezone_mismatch_note' => $capturedTimezone !== $practiceTimezone
                ? sprintf(
                    'Booked in %s — your practice is now set to %s.',
                    TherapistTimezone::label($capturedTimezone),
                    TherapistTimezone::label($practiceTimezone),
                )
                : null,
            'duration_minutes' => (int) $appointment->duration,
            'type' => $appointment->type->value,
            'type_label' => $appointment->type->label(),
            'location_type' => $appointment->location_type->value,
            'therapist_location_id' => $appointment->therapist_location_id !== null
                ? EncryptedId::encode((int) $appointment->therapist_location_id)
                : null,
            'location_label' => $appointment->location_type === AppointmentLocationType::Private
                ? 'Private'
                : (string) ($appointment->therapistLocation?->name ?? 'Clinic'),
            'status' => $appointment->status->value,
            'display_status' => $appointment->displayStatusValue(),
            'status_label' => $appointment->displayStatusLabel(),
            'can_revert_to_scheduled' => ! $appointmentClock->endAt($appointment, $practiceTimezone)->isPast(),
            'phone_display' => filled($phone)
                ? app(PhoneDisplayFormatter::class)->format($phone)
                : null,
            'notes' => (string) ($appointment->notes ?? ''),
            'injury_title' => $appointment->injury?->title,
        ];
    }
}
