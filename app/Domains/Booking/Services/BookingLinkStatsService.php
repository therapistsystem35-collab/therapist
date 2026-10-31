<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Booking\Interface\IBookingLinkVisitRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;

/**
 * The Booking tab's "this month" line: visits to the booking link and bookings made from it, for the
 * practice's calendar month so far. Counts only, no personal data.
 */
final class BookingLinkStatsService
{
    public function __construct(
        private readonly IBookingLinkVisitRepository $visits,
        private readonly IBookingRequestRepository $requests,
        private readonly IAppointmentClock $clock,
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
