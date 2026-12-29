<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** A location the patient can book at. */
final class BookingLocationOptionData extends Data
{
    public function __construct(
        public string $key,
        public string $id,
        public string $name,
    ) {}
}
