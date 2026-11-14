<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Computes when a WhatsApp appointment reminder job should run for a given start time.
 *
 * Relative and fixed-time modes share the same instant ladder once fixed-time window
 * gating (current vs future batch window) has already been applied by the caller.
 *
 * Pure instant math: callers pass zoned instants from IAppointmentClock, so the
 * result is correct in any practice zone. The returned instant keeps the zone of
 * the input it was derived from.
 */
final class AppointmentReminderSendInstantResolver
{
    private const int FALLBACK_DELAY_MINUTES = 10;

    private const int IMMEDIATE_LEAD_MINUTES = 10;

    public static function resolve(CarbonInterface $startAt, ReminderMode $mode, CarbonInterface $now): ?CarbonImmutable
    {
        unset($mode);

        $startAt = CarbonImmutable::instance($startAt);
        $now = CarbonImmutable::instance($now);

        if ($startAt->lte($now)) {
            return null;
        }

        $minutesUntilStart = (int) $now->diffInMinutes($startAt, false);

        if ($minutesUntilStart < self::IMMEDIATE_LEAD_MINUTES) {
            return $now;
        }

        $twentyFourHoursBeforeStart = $startAt->subHours(24);

        if ($twentyFourHoursBeforeStart->gt($now)) {
            return $twentyFourHoursBeforeStart;
        }

        return $now->addMinutes(self::FALLBACK_DELAY_MINUTES);
    }

    /** When the 24-hour reminder is planned to go out, or null once that moment has passed. */
    public static function plannedSendAt(CarbonInterface $startAt, CarbonInterface $now): ?CarbonImmutable
    {
        $plannedAt = CarbonImmutable::instance($startAt)->subHours(24);

        return $plannedAt->gt(CarbonImmutable::instance($now)) ? $plannedAt : null;
    }
}
