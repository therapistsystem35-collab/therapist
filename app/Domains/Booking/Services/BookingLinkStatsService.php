<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Repositories\BookingLinkVisitRepository;

/**
 * The Booking tab's "this month" line: visits to the booking link and bookings made from it, for the
 * practice's calendar month so far. Counts only, no personal data.
 */
final class BookingLinkStatsService
{
    public function __construct(
        private readonly BookingLinkVisitRepository $visits,
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
    ) {}

    /**
     * @return array{visits: int, bookings: int}
     */
    public function thisMonth(int $therapistId): array
    {
        $now = $this->clock->nowFor($therapistId);
        $start = $now->startOfMonth();

        return [
            'visits' => $this->visits->visitsBetween($therapistId, $start->toDateString(), $now->toDateString()),
            'bookings' => $this->requests->countCreatedBetween($therapistId, $start, $start->addMonth()),
        ];
    }
}
