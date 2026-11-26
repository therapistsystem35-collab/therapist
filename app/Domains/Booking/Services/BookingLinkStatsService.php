<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Repositories\BookingLinkVisitRepository;
use App\Domains\Booking\Repositories\BookingRequestRepository;

/**
 * The Booking tab's "this month" line: visits to the booking link and bookings made from it, for the
 * practice's calendar month so far, with the visits and the bookings split by source (whatsapp, instagram,
 * qr, direct). Counts only, no personal data.
 */
final class BookingLinkStatsService
{
    public function __construct(
        private readonly BookingLinkVisitRepository $visits,
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
        private readonly BookingRequestRepository $requestsBySource,
    ) {}

    /**
     * @return array{visits: int, bookings: int, visits_by_src: array<string, int>, bookings_by_src: array<string, int>}
     */
    public function thisMonth(int $therapistId): array
    {
        $now = $this->clock->nowFor($therapistId);
        $start = $now->startOfMonth();

        $bySource = $this->visits->visitsBySource($therapistId, $start->toDateString(), $now->toDateString());
        $bookingsBySource = $this->requestsBySource->countCreatedBySourceBetween($therapistId, $start, $start->addMonth());

        return [
            'visits' => array_sum($bySource),
            'bookings' => $this->requests->countCreatedBetween($therapistId, $start, $start->addMonth()),
            'visits_by_src' => $bySource,
            'bookings_by_src' => $bookingsBySource,
        ];
    }
}
