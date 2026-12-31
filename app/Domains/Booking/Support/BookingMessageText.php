<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Support\Localization\PublicLocale;

/**
 * Small formatting helpers shared by the pending sheet's WhatsApp text and the therapist email.
 */
final class BookingMessageText
{
    public static function normalizeLocale(?string $locale): string
    {
        return PublicLocale::normalize(strtolower(substr((string) $locale, 0, 2)));
    }
}
