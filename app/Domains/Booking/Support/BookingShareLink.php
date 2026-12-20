<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * "Save to my WhatsApp": opens the patient's own WhatsApp with the booking and its private link already
 * typed. TheraLink sends nothing.
 */
final class BookingShareLink
{
    public static function save(CarbonImmutable $date, string $time, string $location, string $url): string
    {
        $text = __('booking.share.save', [
            'date' => BookingPatientDate::shortDay($date).' '.$date->format('Y'),
            'time' => BookingPatientDate::time($time),
            'location' => $location,
            'url' => $url,
        ]);

        return 'https://wa.me/?text='.rawurlencode((string) $text);
    }
}
