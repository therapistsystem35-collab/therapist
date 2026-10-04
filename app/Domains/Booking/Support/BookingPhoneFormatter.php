<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * How a phone number is shown to people: libphonenumber INTERNATIONAL format ("+961 3 123 456"), or
 * NATIONAL ("71 123 456") back in the number field next to the country code select. A number it
 * cannot read is shown as typed, so a phone never disappears from a page.
 */
final class BookingPhoneFormatter
{
    public static function international(string $raw, string $defaultRegion = 'LB'): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($raw, $defaultRegion);
        } catch (NumberParseException) {
            return $raw;
        }

        return $util->isPossibleNumber($number) ? $util->format($number, PhoneNumberFormat::INTERNATIONAL) : $raw;
    }

    public static function national(string $raw, string $defaultRegion = 'LB'): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($raw, $defaultRegion);
        } catch (NumberParseException) {
            return $raw;
        }

        return $util->isPossibleNumber($number) ? $util->format($number, PhoneNumberFormat::NATIONAL) : $raw;
    }
}
