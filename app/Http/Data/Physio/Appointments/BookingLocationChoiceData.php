<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** A clinic location in a booking modal's picker. */
final class BookingLocationChoiceData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
