<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** The success popup of a booking confirmed at once, with its private manage link. */
final class BookingSavedData extends Data
{
    public function __construct(
        public string $when,
        public string $location,
        public string $url,
        public string $whatsAppUrl,
    ) {}
}
