<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonImmutable;

/**
 * A patient never holds two overlapping appointments through online booking, whatever the location.
 * Read under the therapist lock by the confirm, accept and change paths. Cancelled and missed
 * appointments hold no time. The therapist's own manual booking is not restricted by this.
 */
final class BookingPatientOverlap
{
    public function has(int $therapistId, int $patientId, string $date, string $startTime, int $durationMin, ?int $exceptAppointmentId = null): bool
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
        $start = self::minutes($startTime);
        $end = $start + $durationMin;

        // The day before too, for an appointment that runs past midnight.
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistId)
            ->where('patient_id', $patientId)
            ->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Completed->value])
            ->whereDate('date', '>=', $day->subDay()->toDateString())
            ->whereDate('date', '<=', $day->addDay()->toDateString())
            ->when($exceptAppointmentId !== null, fn ($q) => $q->whereKeyNot($exceptAppointmentId))
            ->get(['id', 'date', 'time', 'duration'])
            ->contains(function (AppointmentSchedule $other) use ($day, $start, $end): bool {
                $offset = (int) round($day->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $other->date->toDateString(), 'UTC'), false)) * 1440;
                $otherStart = $offset + self::minutes((string) $other->time);

                return $otherStart < $end && $start < $otherStart + (int) $other->duration;
            });
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }
}
