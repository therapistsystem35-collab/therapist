<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Data;

/** Query of GET /api/patient/booking/slots. Both ids are encrypted. */
final class BookingSlotsQueryData extends Data
{
    public function __construct(
        public string $therapistId,
        public string $locationId,
        #[DateFormat('Y-m-d')]
        public string $date,
    ) {}
}
