<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** A booked visit that falls inside a time-off block being added. */
final class BlockedAppointmentData extends Data
{
    public function __construct(
        public string $date,
        public string $time,
        public string $patient,
    ) {}
}
