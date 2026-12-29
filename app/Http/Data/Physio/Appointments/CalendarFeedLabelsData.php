<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** Calendar copy for online bookings and requests. */
final class CalendarFeedLabelsData extends Data
{
    public function __construct(
        public string $onlineBooked,
        public string $requestStatus,
        public string $requestHeld,
        public string $requestOpen,
    ) {}
}
