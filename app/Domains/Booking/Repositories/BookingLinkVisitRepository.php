<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBookingLinkVisitRepository;
use Illuminate\Support\Facades\DB;

final class BookingLinkVisitRepository implements IBookingLinkVisitRepository
{
    public function increment(int $therapistId, string $date): void
    {
        // One statement, so two visits at the same moment never lose a count.
        DB::statement(
            'INSERT INTO booking_link_visits (therapist_id, date, visits) VALUES (?, ?, 1)
             ON CONFLICT (therapist_id, date) DO UPDATE SET visits = booking_link_visits.visits + 1',
            [$therapistId, $date],
        );
    }

    public function visitsBetween(int $therapistId, string $fromDate, string $toDate): int
    {
        return (int) DB::table('booking_link_visits')
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->sum('visits');
    }
}
