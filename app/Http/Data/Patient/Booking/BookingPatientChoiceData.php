<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Data;

/** A file the viewer may book for: their own or a dependant's. */
final class BookingPatientChoiceData extends Data
{
    public function __construct(
        public string $personKey,
        public string $key,
        public string $id,
        public string $name,
        public string $fileNo,
        public string $label,
    ) {}
}
