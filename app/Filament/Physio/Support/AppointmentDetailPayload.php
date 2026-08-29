<?php

declare(strict_types=1);

namespace App\Filament\Physio\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Illuminate\Support\Carbon;

/**
 * View payload for the shared appointment detail overlay.
 *
 * The overlay renders entirely client-side from this array so opening it
 * costs no Livewire round-trip; it is shipped with the data that already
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
    ): array {
        $timeHHMM = substr((string) $appointment->time, 0, 5);
        $phone = $patientPhone ?? $appointment->patient?->user?->phone;
        $patientId = $appointment->patient_id !== null ? (int) $appointment->patient_id : null;
        $isGuest = filled($appointment->guest_patient_name);

        return [
            'id' => (int) $appointment->id,
            'editId' => EncryptedId::encode((int) $appointment->id),
            'patientName' => self::displayName($appointment, $patientName),
            'dateLabel' => $appointment->date->format('D, M d'),
            'timeLabel' => Carbon::parse($timeHHMM)->format('g:i A'),
            'durationMinutes' => (int) $appointment->duration,
            'typeLabel' => $appointment->type->label(),
            'typeClass' => self::typeClass($appointment->type),
            'locationLabel' => $appointment->location_type->label(),
            'isPrivateLocation' => $appointment->location_type === AppointmentLocationType::Private,
            'statusValue' => $appointment->status->value,
            'statusLabel' => $appointment->status->label(),
            'canRevertToScheduled' => ! $appointment->isPast(),
            'phone' => $phone,
            'phoneDisplay' => filled($phone)
                ? app(PhoneDisplayFormatter::class)->format($phone)
                : null,
            'notes' => $appointment->notes,
            'patientUrl' => ($patientId !== null && ! $isGuest)
                ? PatientProfile::getUrl(['patient_id' => EncryptedId::encode($patientId)], panel: 'physio')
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
}
