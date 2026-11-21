<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;

/**
 * "Upcoming": still Scheduled and starting after now, both read as wall clocks in the
 * therapist's practice zone. The chain counts (SQL, `date + time > :localNow`) and the
 * per-row flag (PHP, below) compare the same strings, so a count and its filter always agree.
 * A Scheduled row whose start has passed is neither upcoming nor completed.
 */
final class AppointmentUpcomingRule
{
    /** Now in the practice zone, in the `Y-m-d H:i:s` form `date + time` compares against. */
    public static function localNow(IAppointmentClock $clock, int $therapistId): string
    {
        return $clock->nowFor($therapistId)->format('Y-m-d H:i:s');
    }

    public static function matches(AppointmentSchedule $appointment, string $localNow): bool
    {
        return $appointment->status === AppointmentStatus::Scheduled
            && $appointment->date->format('Y-m-d').' '.substr((string) $appointment->time, 0, 8) > $localNow;
    }
}
