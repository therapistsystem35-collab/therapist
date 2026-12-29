<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

final class BookingSlotData extends Data
{
    public function __construct(
        /** H:i */
        public string $start,
        public string $label,
    ) {}
}
