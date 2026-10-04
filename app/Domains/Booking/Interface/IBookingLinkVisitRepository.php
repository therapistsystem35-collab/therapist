<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

/**
 * Daily visit counters of a therapist's booking link. No IP, no cookie, no personal data.
 */
interface IBookingLinkVisitRepository
{
    /**
     * Adds one visit to the therapist's counter for that practice local date (Y-m-d).
     */
    public function increment(int $therapistId, string $date): void;

    /**
     * Visits on the dates within [$fromDate, $toDate], both inclusive.
     */
    public function visitsBetween(int $therapistId, string $fromDate, string $toDate): int;
}
