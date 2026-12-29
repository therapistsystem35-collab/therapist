<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Patients;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use Spatie\LaravelData\Data;

/** The patient's next visit in a patient header. */
final class NextAppointmentData extends Data
{
    public function __construct(
        /** Y-m-d */
        public ?string $date,
        public ?string $time,
    ) {}

    public static function forAppointment(?AppointmentSchedule $next): ?self
    {
        return $next === null ? null : new self(
            date: $next->date->toDateString(),
            time: $next->time ? TherapistTimezone::formatTime($next) : null,
        );
    }
}
