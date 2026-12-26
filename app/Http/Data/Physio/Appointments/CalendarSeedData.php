<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** The month a patient's appointment calendar opens on. */
final class CalendarSeedData extends Data
{
    public function __construct(
        public int $year,
        public int $month,
    ) {}
}
