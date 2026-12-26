<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Support\Collection;

/**
 * Plain props for the appointments schedule PDF (resources/js/print/AppointmentsScheduleReport.tsx).
 */
final class AppointmentsSchedulePrintProps
{
    public function __construct(
        private readonly PhoneDisplayFormatter $phones,
    ) {}

    /**
     * @param  Collection<int, AppointmentSchedule>  $appointments
     * @return list<array{time: string, duration: string, patient: string, phone: string, caseTitle: string, type: string, status: string, notes: string}>
     */
    public function rows(Collection $appointments): array
    {
        return $appointments
            ->sortBy('time')
            ->values()
            ->map(fn (AppointmentSchedule $appointment): array => $this->row($appointment))
            ->all();
    }

    /**
     * @param  Collection<int, AppointmentSchedule>  $appointments
     */
    public function hoursLabel(Collection $appointments): string
    {
        $totalMinutes = (int) $appointments
            ->reject(fn (AppointmentSchedule $a): bool => $a->status === AppointmentStatus::Cancelled)
            ->sum(fn (AppointmentSchedule $a): int => (int) $a->duration);

        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        return match (true) {
            $totalMinutes === 0 => '0m booked',
            $hours === 0 => "{$minutes}m booked",
            $minutes === 0 => "{$hours}h booked",
            default => "{$hours}h {$minutes}m booked",
        };
    }

    /**
     * @return array{time: string, duration: string, patient: string, phone: string, caseTitle: string, type: string, status: string, notes: string}
     */
    private function row(AppointmentSchedule $appointment): array
    {
        $phone = $appointment->patient?->user?->phone;
        $first = $appointment->patient?->user?->first_name ?? '';
        $last = $appointment->patient?->user?->last_name ?? '';
        $name = filled($appointment->guest_patient_name)
            ? trim((string) $appointment->guest_patient_name)
            : trim($first.' '.$last);

        $notes = trim((string) ($appointment->notes ?? ''));

        return [
            'time' => TherapistTimezone::formatTimeRange($appointment),
            'duration' => ((int) $appointment->duration).'m',
            'patient' => $name !== '' ? $name : '—',
            'phone' => blank($phone) ? '—' : $this->phones->format((string) $phone),
            'caseTitle' => (string) ($appointment->injury?->title ?? '—'),
            'type' => $appointment->type->label(),
            'status' => $appointment->displayStatusLabel(),
            'notes' => $notes !== '' ? $notes : '—',
        ];
    }
}
