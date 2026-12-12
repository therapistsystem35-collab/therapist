<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IBookingLinkStatsService;

/**
 * The Booking tab's "this month" numbers for the practice's calendar month so far: unique people who
 * opened the link, the public link bookings by outcome, and the share of those people who sent a request.
 * Counts only, no personal data. Patient panel bookings are not part of it.
 */
final class BookingLinkStatsService implements IBookingLinkStatsService
{
    public function __construct(
        private readonly IBookingLinkVisitorRepository $visitors,
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
    ) {}

    public function thisMonth(int $therapistId): array
    {
        $start = $this->clock->nowFor($therapistId)->startOfMonth();
        $end = $start->addMonth();
        $month = $start->toDateString();

        $visits = $this->visitors->countForMonth($therapistId, $month);
        $outcomes = $this->requests->countPublicLinkOutcomesBetween($therapistId, $start, $end);
        $min = (int) config('booking.stats.min_visits_for_conversion');

        $conversion = null;

        if ($visits > 0 && $visits >= $min) {
            $converted = $this->visitors->countConverted($therapistId, $month, $start, $end);
            $conversion = min(100, (int) round($converted / $visits * 100));
        }

        $sources = [];

        foreach ($this->visitors->countBySource($therapistId, $month) as $key => $count) {
            $sources[] = ['key' => $key, 'visits' => $count];
        }

        return [
            'visits' => $visits,
            'bookings' => $outcomes['bookings'],
            'waiting' => $outcomes['waiting'],
            'declined' => $outcomes['declined'],
            'conversion' => $conversion,
            'sources' => $sources,
        ];
    }
}
