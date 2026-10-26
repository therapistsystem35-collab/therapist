<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * The one way the public pages say when the next free time is: "Today, 10:30 AM", "Tomorrow, 10:30 AM"
 * or "Wed 28 Oct, 10:30 AM". The landing line and the location cards both use it.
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
        $clock = CarbonImmutable::createFromFormat('H:i', $time)->translatedFormat('g:i A');

        return match (true) {
            $date === $today => __('booking.landing.when_today', ['time' => $clock]),
            $date === CarbonImmutable::parse($today)->addDay()->toDateString() => __('booking.landing.when_tomorrow', ['time' => $clock]),
            default => __('booking.landing.when_day', ['day' => $day->translatedFormat('D j M'), 'time' => $clock]),
        };
    }
}
