<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Small formatting helpers shared by the patient message and the therapist email.
 */
final class BookingMessageText
{
    /**
     * Arabic when the name is written in Arabic, otherwise English. Requests carry no language column
     * (spec 16.5), so the name is the only signal for a message sent after the patient's browser is gone.
     */
    public static function localeForName(?string $name): string
    {
        return preg_match('/\p{Arabic}/u', (string) $name) === 1 ? 'ar' : 'en';
    }

    public static function normalizeLocale(?string $locale): string
    {
        return strtolower(substr((string) $locale, 0, 2)) === 'ar' ? 'ar' : 'en';
    }
}
