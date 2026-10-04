<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * "Ahmad Nasser" becomes "Ah***d N." (spec 7.2 step 4 item 3). Short first names keep
 * only their first letter, so a three letter name is never shown whole.
 */
final class BookingNameMasker
{
    public static function mask(?string $firstName, ?string $lastName): string
    {
        $first = trim((string) $firstName);
        $last = trim((string) $lastName);

        $maskedFirst = match (true) {
            $first === '' => '',
            mb_strlen($first) <= 3 => mb_substr($first, 0, 1).'***',
            default => mb_substr($first, 0, 2).'***'.mb_substr($first, -1),
        };

        $initial = $last !== '' ? mb_substr($last, 0, 1).'.' : '';

        $masked = trim($maskedFirst.' '.$initial);

        return $masked !== '' ? $masked : '***';
    }
}
