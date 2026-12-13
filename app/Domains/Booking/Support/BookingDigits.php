<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Arabic-Indic and Persian digits as 0 to 9, for what a patient types with an Arabic keyboard.
 */
final class BookingDigits
{
    private const array MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function toAscii(string $value): string
    {
        return strtr($value, self::MAP);
    }
}
