<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Support\BookingSource;
use Illuminate\Support\Facades\DB;

/**
 * Daily visit counters of a therapist's booking link, one per source (whatsapp, instagram, qr, direct).
 * No IP, no cookie, no personal data.
 */
final class BookingLinkVisitRepository
{
    /**
     * Adds one visit to the therapist's counter for that practice local date (Y-m-d) and source.
     */
    public function increment(int $therapistId, string $date, string $src = BookingSource::DIRECT): void
    {
        // One statement, so two visits at the same moment never lose a count.
        DB::statement(
            'INSERT INTO booking_link_visits (therapist_id, date, src, visits) VALUES (?, ?, ?, 1)
             ON CONFLICT (therapist_id, date, src) DO UPDATE SET visits = booking_link_visits.visits + 1',
            [$therapistId, $date, $src],
        );
    }

    /**
     * Visits per source on the dates within [$fromDate, $toDate], both inclusive. Only sources with a
     * count appear.
     *
     * @return array<string, int>
     */
    public function visitsBySource(int $therapistId, string $fromDate, string $toDate): array
    {
        $rows = DB::table('booking_link_visits')
            ->where('therapist_id', $therapistId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->groupBy('src')
            ->selectRaw('src, SUM(visits) AS total')
            ->pluck('total', 'src');

        $counts = [];

        foreach (BookingSource::ALL as $src) {
            if ((int) ($rows[$src] ?? 0) > 0) {
                $counts[$src] = (int) $rows[$src];
            }
        }

        return $counts;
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
