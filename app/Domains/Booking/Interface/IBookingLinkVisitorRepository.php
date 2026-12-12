<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use Carbon\CarbonImmutable;

/**
 * Unique visitors of a therapist's booking link, one row per person per practice month.
 */
interface IBookingLinkVisitorRepository
{
    /**
     * Inserts the visitor unless either hash already exists for that therapist and month (one statement,
     * no conflict target, so both unique keys are honoured). Returns the rows inserted: 1, or 0 when the
     * person was already counted.
     */
    public function insertIfNew(int $therapistId, string $month, string $visitorHash, ?string $fallbackHash, string $src, CarbonImmutable $now): int;

    /**
     * Adds a page view to the row the hashes belong to. A debug counter, never shown.
     */
    public function touch(int $therapistId, string $month, string $visitorHash, ?string $fallbackHash, CarbonImmutable $now): void;

    public function countForMonth(int $therapistId, string $month): int;

    /**
     * Visitors per source for the month. Only sources with a count appear.
     *
     * @return array<string, int>
     */
    public function countBySource(int $therapistId, string $month): array;

    /**
     * Visitors of the month with a public link request created within [$from, $to), matched on either hash.
     */
    public function countConverted(int $therapistId, string $month, CarbonImmutable $from, CarbonImmutable $to): int;
}
