<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** What the "Change time" picker looks up: days and times at the same therapist. */
final class BookingChangeTargetData extends Data
{
    public function __construct(
        public string $therapistId,
        public string $locationId,
        /** Y-m-d */
        public string $date,
        /** H:i */
        public string $time,
    ) {}
}
