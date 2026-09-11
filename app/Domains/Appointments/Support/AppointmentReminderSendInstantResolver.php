<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;

/**
 * Computes when a WhatsApp appointment reminder job should run for a given start time.
 *
 * Relative and fixed-time modes share the same instant ladder once fixed-time window
 * gating (current vs future batch window) has already been applied by the caller.
 */
final class AppointmentReminderSendInstantResolver
{
    private const int FALLBACK_DELAY_MINUTES = 10;

    private const int IMMEDIATE_LEAD_MINUTES = 10;

    public static function resolve(Carbon $startAt, ReminderMode $mode, Carbon $now): ?Carbon
    {
        unset($mode);

        $timezone = (string) config('app.timezone');
        $now = $now->copy()->timezone($timezone);
        $startAt = $startAt->copy()->timezone($timezone);

        if ($startAt->lte($now)) {
            return null;
        }

        $minutesUntilStart = (int) $now->diffInMinutes($startAt, false);

        if ($minutesUntilStart < self::IMMEDIATE_LEAD_MINUTES) {
            return $now->copy();
        }

        $twentyFourHoursBeforeStart = $startAt->copy()->subHours(24);

        if ($twentyFourHoursBeforeStart->gt($now)) {
            return $twentyFourHoursBeforeStart;
        }

        return $now->copy()->addMinutes(self::FALLBACK_DELAY_MINUTES);
    }
}
