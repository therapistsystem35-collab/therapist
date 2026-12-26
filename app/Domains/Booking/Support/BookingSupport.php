<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * The support contact beside "Lost your code?": booking.support_* when set, else the site contact values.
 */
final class BookingSupport
{
    public static function whatsapp(): ?string
    {
        $value = trim((string) (config('booking.support_whatsapp') ?: config('contact.phone_e164')));

        return $value === '' ? null : $value;
    }

    public static function email(): ?string
    {
        $value = trim((string) (config('booking.support_email') ?: config('contact.to_email')));

        return $value === '' ? null : $value;
    }
}
