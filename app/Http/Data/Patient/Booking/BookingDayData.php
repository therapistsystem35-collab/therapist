<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

final class BookingDayData extends Data
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        public string $label,
    ) {}
}
