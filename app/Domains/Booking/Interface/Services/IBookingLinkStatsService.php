<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

interface IBookingLinkStatsService
{
    /**
     * The practice's calendar month so far. `visits` are unique people; `bookings`, `waiting` and `declined`
     * are public link requests created in the month by outcome; `conversion` is a percent, null while there
     * are too few visitors; `sources` are the visitors by source in a fixed order, zeros left out.
     *
     * @return array{visits: int, bookings: int, waiting: int, declined: int, conversion: int|null, sources: list<array{key: string, visits: int}>}
     */
    public function thisMonth(int $therapistId): array;
}
