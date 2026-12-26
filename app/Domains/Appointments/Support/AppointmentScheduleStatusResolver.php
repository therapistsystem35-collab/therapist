<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\Enums\AppointmentStatus;
use Carbon\CarbonInterface;

/**
 * Resolves appointment status after a schedule (date/time/duration) change.
 *
 * Therapist-set exceptional statuses (Cancelled, Missed) are preserved, except that
 * Missed needs a started appointment: moved to a start still ahead, it is Scheduled again.
 * Auto-managed statuses (Scheduled, Completed) follow the end-time clock:
 * past → Completed, future → Scheduled.
 */
final class AppointmentScheduleStatusResolver
{
    public static function afterScheduleChange(
        AppointmentStatus $current,
        CarbonInterface $endTime,
        CarbonInterface $startTime,
    ): AppointmentStatus {
        if ($current === AppointmentStatus::Missed && $startTime->isFuture()) {
            return AppointmentStatus::Scheduled;
        }

        if (self::isTherapistConditioned($current)) {
            return $current;
        }

        return $endTime->isPast()
            ? AppointmentStatus::Completed
            : AppointmentStatus::Scheduled;
    }

    /**
     * Statuses set intentionally by the therapist (or workflow) that must not
     * be overwritten by the past/future clock rule on edit.
     */
    public static function isTherapistConditioned(AppointmentStatus $status): bool
    {
        return match ($status) {
            AppointmentStatus::Cancelled,
            AppointmentStatus::Missed => true,
            default => false,
        };
    }
}
