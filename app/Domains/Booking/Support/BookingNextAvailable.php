<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * The one way the public pages say when the next free time is: "Today, 10:30 AM", "Tomorrow, 10:30 AM"
 * or "Wed 4 Nov, 10:30 AM", in Arabic with Levantine months and صباحاً / مساءً (BookingPatientDate). The
 * landing line, the choice cards and the location cards all use it.
 */
final class BookingNextAvailable
{
    /**
     * @param  string  $date  Y-m-d, practice local
     * @param  string  $time  H:i, practice local
     * @param  string  $today  Y-m-d, today on the practice clock
     */
    public static function when(string $date, string $time, string $today): string
    {
        $day = CarbonImmutable::parse($date);
        $clock = BookingPatientDate::time($time);

        return match (true) {
            $date === $today => __('booking.landing.when_today', ['time' => $clock]),
            $date === CarbonImmutable::parse($today)->addDay()->toDateString() => __('booking.landing.when_tomorrow', ['time' => $clock]),
            default => __('booking.landing.when_day', ['day' => BookingPatientDate::shortDay($day), 'time' => $clock]),
        };
    }
}
