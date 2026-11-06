<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use Illuminate\Support\Facades\DB;

/**
 * Daily visit counters of a therapist's booking link. No IP, no cookie, no personal data.
 */
final class BookingLinkVisitRepository
{
    /**
     * Adds one visit to the therapist's counter for that practice local date (Y-m-d).
     */
    public function increment(int $therapistId, string $date): void
    {
        // One statement, so two visits at the same moment never lose a count.
        DB::statement(
            'INSERT INTO booking_link_visits (therapist_id, date, visits) VALUES (?, ?, 1)
             ON CONFLICT (therapist_id, date) DO UPDATE SET visits = booking_link_visits.visits + 1',
            [$therapistId, $date],
        );
    }

    /**
     * Visits on the dates within [$fromDate, $toDate], both inclusive.
     */
    public function visitsBetween(int $therapistId, string $fromDate, string $toDate): int
    {
        return (int) DB::table('booking_link_visits')
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->sum('visits');
    }
}
