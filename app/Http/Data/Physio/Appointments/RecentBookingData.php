<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** An online request booked in the last days, shown under the open requests. */
final class RecentBookingData extends Data
{
    public function __construct(
        public string $name,
        public bool $returning,
        public string $typeLabel,
        public string $dateLabel,
        public string $timeLabel,
        public string $locationName,
    ) {}
}
