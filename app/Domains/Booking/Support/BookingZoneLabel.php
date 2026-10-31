<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use IntlTimeZone;

/**
 * The practice zone as the patient reads it, in the page language: "Beirut time", "توقيت بيروت"
 * (spec 6.3 item 2). A zone with a `booking.zones.*` line uses it; any other zone falls back to the
 * ICU name in the same locale ("Lebanon Time", "توقيت لبنان"), so the label never mixes languages.
 */
final class BookingZoneLabel
{
    public static function for(string $zone, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $key = 'booking.zones.'.$zone;

        if (trans()->hasForLocale($key, $locale)) {
            return (string) __($key, [], $locale);
        }

        $name = IntlTimeZone::createTimeZone($zone)->getDisplayName(false, IntlTimeZone::DISPLAY_GENERIC_LOCATION, $locale);

        return $name !== false && $name !== '' ? $name : $zone;
    }
}
