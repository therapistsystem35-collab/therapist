<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** Query of GET /api/patient/booking/days. Both ids are encrypted. */
final class BookingDaysQueryData extends Data
{
    public function __construct(
        public string $therapistId,
        public string $locationId,
    ) {}
}
