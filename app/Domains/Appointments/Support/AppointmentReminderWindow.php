<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Therapists\Enums\ReminderMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Compares whether two appointment starts belong to the same reminder suppression window.
 *
 * Relative mode: calendar day. Fixed-time mode: daily batch cycle anchored at reminder_time.
 */
final class AppointmentReminderWindow
{
    public static function sameWindow(
        ReminderMode $mode,
        CarbonInterface $originalStart,
        CarbonInterface $newStart,
        string $reminderTimeHms,
        string $timezone,
    ): bool {
        if ($mode === ReminderMode::Relative) {
            return $originalStart->copy()->timezone($timezone)->toDateString()
                === $newStart->copy()->timezone($timezone)->toDateString();
        }

        return self::fixedTimeBatchAnchorKey($originalStart, $reminderTimeHms, $timezone)
            === self::fixedTimeBatchAnchorKey($newStart, $reminderTimeHms, $timezone);
    }

    public static function fixedTimeBatchAnchorKey(
        CarbonInterface $startAt,
        string $reminderTimeHms,
        string $timezone,
    ): string {
        $startAt = Carbon::instance($startAt)->timezone($timezone);
        $time = trim($reminderTimeHms);

        $candidate = Carbon::parse($startAt->toDateString().' '.$time, $timezone);

        if ($startAt->lte($candidate)) {
            $candidate = $candidate->subDay();
        }

        while ($startAt->gt($candidate->copy()->addHours(24))) {
            $candidate = $candidate->addDay();
        }

        return $candidate->toIso8601String();
    }
}
