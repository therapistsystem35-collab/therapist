<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Data;

/** Body of POST /api/patient/booking/requests/{id}/change: the new place, day and time at the same therapist. */
final class ChangeBookingData extends Data
{
    public function __construct(
        public string $locationId,
        #[DateFormat('Y-m-d')]
        public string $date,
        #[DateFormat('H:i')]
        public string $time,
    ) {}
}
