<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonInterface;

final class MapAppointmentRow
{
    /**
     * @return array{
     *     id: int,
     *     date: string,
     *     start_time: string,
     *     status: string,
     *     patient_id: int|null,
     *     patient_name: string|null
     * }
     */
    public static function map(AppointmentSchedule $appointment): array
    {
        $status = $appointment->status instanceof AppointmentStatus
            ? $appointment->status->value
            : (string) $appointment->status;

        $date = $appointment->date instanceof CarbonInterface
            ? $appointment->date->format('Y-m-d')
            : (string) $appointment->date;

        $time = (string) $appointment->time;
        if (preg_match('/^\d{2}:\d{2}/', $time) === 1) {
            $time = substr($time, 0, 5);
        }

        $patientName = null;
        if ($appointment->patient !== null) {
            $name = $appointment->patient->fullName();
            $patientName = $name !== '' ? $name : null;
        }

        if ($patientName === null && is_string($appointment->guest_patient_name)) {
            $guest = trim($appointment->guest_patient_name);
            $patientName = $guest !== '' ? $guest : null;
        }

        return [
            'id' => (int) $appointment->id,
            'date' => $date,
            'start_time' => $time,
            'status' => $status,
            'patient_id' => $appointment->patient_id !== null
                ? (int) $appointment->patient_id
                : null,
            'patient_name' => $patientName,
        ];
    }
}
