<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Everything one therapist + location + patient type needs for a date range,
 * loaded once (fixed number of queries) and evaluated per day in memory.
 *
 * Times are Unix timestamps. Occupant ends already include the therapist's
 * buffer, so every occupant reads as [start, end + buffer). Blocks are one
 * continuous interval each, from their start date and time to their end date
 * and time.
 */
final readonly class AvailabilityContext
{
    /**
     * @param  array<string, array{duration: int, step: int}>  $sessions  patient type value => the current session length and start spacing
     * @param  array<int, list<array{start: string, end: string}>>  $ranges  weekday (0 = Sunday) => ranges
     * @param  list<array{start_date: string, end_date: string, start: ?int, end: ?int}>  $blocks  start and end are null for whole days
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
        public array $sessions,
        public int $minNoticeHours,
        public int $capacity,
        public ?int $dailyCap,
        public array $ranges,
        public array $blocks,
        public array $here,
        public array $elsewhere,
        public array $dailyOnline,
    ) {}

    /**
     * The same occupancy, hours and blocks with another session length and start spacing, so several
     * patient types share one load (only these two differ between them).
     */
    public function withSession(int $durationMin, int $stepMin): self
    {
        return new self(
            zone: $this->zone,
            zoneLabel: $this->zoneLabel,
            now: $this->now,
            today: $this->today,
            lastDate: $this->lastDate,
            fromDate: $this->fromDate,
            toDate: $this->toDate,
            durationMin: $durationMin,
            bufferMin: $this->bufferMin,
            stepMin: $stepMin,
            sessions: $this->sessions,
            minNoticeHours: $this->minNoticeHours,
            capacity: $this->capacity,
            dailyCap: $this->dailyCap,
            ranges: $this->ranges,
            blocks: $this->blocks,
            here: $this->here,
            elsewhere: $this->elsewhere,
            dailyOnline: $this->dailyOnline,
        );
    }
}
