<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Settings Actions receive untyped request input. An id, weekday or capacity is accepted only as an
 * int or a string of plain digits, so "1.5", " 3", "-2" and arrays never slip through a cast.
 */
final class BookingInt
{
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
