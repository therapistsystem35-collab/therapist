<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Everything one therapist + location + patient type needs for a date range,
 * loaded once (fixed number of queries) and evaluated per day in memory.
 *
 * Times are Unix timestamps. Occupant ends already include the therapist's
 * buffer, so every occupant reads as [start, end + buffer).
 */
final readonly class AvailabilityContext
{
    /**
     * @param  array<int, list<array{start: string, end: string}>>  $ranges  weekday (0 = Sunday) => ranges
     * @param  list<array{start_date: string, end_date: string, start_time: ?string, end_time: ?string}>  $blocks
     * @param  list<array{start: int, end: int}>  $here  occupants at this location
     * @param  list<array{start: int, end: int}>  $elsewhere  occupants anywhere else, private, or at a deleted location
     * @param  array<string, int>  $dailyOnline  date => online appointments + active holds (OTP verified pending requests)
     */
    public function __construct(
        public string $zone,
        public string $zoneLabel,
        public int $now,
        public string $today,
        public string $lastDate,
        public string $fromDate,
        public string $toDate,
        public int $durationMin,
        public int $bufferMin,
        public int $stepMin,
        public int $minNoticeHours,
        public int $capacity,
        public ?int $dailyCap,
        public array $ranges,
        public array $blocks,
        public array $here,
        public array $elsewhere,
        public array $dailyOnline,
    ) {}
}
