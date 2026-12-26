<?php

declare(strict_types=1);

namespace App\Core\Analytics\DTO;

use Carbon\CarbonImmutable;

/**
 * One resolved reporting window shared by every analytics widget.
 *
 * Bounds are half-open: [from, to). `from`, `to` and the previous bounds are
 * expressed in the business zone (`timezone`). Timestamp columns hold
 * wall-clock time in the storage zone (`storageTimezone`, the app timezone),
 * so queries must bind the storage*() instants, never UTC ones.
 */
final readonly class AnalyticsPeriod
{
    public const int DAY_BUCKET_MAX_DAYS = 31;

    public const int WEEK_BUCKET_MAX_MONTHS = 6;

    public function __construct(
        public string $preset,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public CarbonImmutable $previousFrom,
        public CarbonImmutable $previousTo,
        public CarbonImmutable $now,
        public bool $compare = true,
        public ?int $planId = null,
        public ?int $therapistId = null,
        public string $timezone = 'Asia/Beirut',
        public string $storageTimezone = 'Asia/Beirut',
    ) {}

    /** Instants to bind to timestamp columns (wall-clock in the storage zone). */
    public function storageFrom(): CarbonImmutable
    {
        return $this->from->setTimezone($this->storageTimezone);
    }

    public function storageTo(): CarbonImmutable
    {
        return $this->to->setTimezone($this->storageTimezone);
    }

    public function storagePreviousFrom(): CarbonImmutable
    {
        return $this->previousFrom->setTimezone($this->storageTimezone);
    }

    public function storagePreviousTo(): CarbonImmutable
    {
        return $this->previousTo->setTimezone($this->storageTimezone);
    }

    /** Practice calendar dates for `date` columns (inclusive start, exclusive end). */
    public function dateFrom(): string
    {
        return $this->from->toDateString();
    }

    public function dateTo(): string
    {
        return $this->to->toDateString();
    }

    public function previousDateFrom(): string
    {
        return $this->previousFrom->toDateString();
    }

    public function previousDateTo(): string
    {
        return $this->previousTo->toDateString();
    }

    /** End of the window, never later than now: series must not run into the future. */
    public function effectiveTo(): CarbonImmutable
    {
        return $this->to->lessThan($this->now) ? $this->to : $this->now;
    }

    /** Whole calendar days covered by the window. */
    public function lengthInDays(): int
    {
        $from = CarbonImmutable::parse($this->from->toDateString(), 'UTC');
        $to = CarbonImmutable::parse($this->to->toDateString(), 'UTC');

        return (int) round($from->diffInDays($to, true));
    }

    /** @return 'day'|'week'|'month' */
    public function bucketUnit(): string
    {
        if ($this->lengthInDays() <= self::DAY_BUCKET_MAX_DAYS) {
            return 'day';
        }

        $from = CarbonImmutable::parse($this->from->toDateString(), 'UTC');
        $to = CarbonImmutable::parse($this->to->toDateString(), 'UTC');

        return $to->lessThanOrEqualTo($from->addMonthsNoOverflow(self::WEEK_BUCKET_MAX_MONTHS)) ? 'week' : 'month';
    }

    /** Exclusive practice-date end, never past today (for `date` columns). */
    public function effectiveDateTo(): string
    {
        $end = $this->effectiveTo();
        $day = CarbonImmutable::parse($end->toDateString(), 'UTC');

        return $end->format('H:i:s') === '00:00:00' ? $day->toDateString() : $day->addDay()->toDateString();
    }

    /** Practice days from `dateFrom()` up to `effectiveDateTo()` (so never past today), at least 1. */
    public function effectiveLengthInDays(): int
    {
        $from = CarbonImmutable::parse($this->dateFrom(), 'UTC');
        $to = CarbonImmutable::parse($this->effectiveDateTo(), 'UTC');

        return max(1, (int) round($from->diffInDays($to, true)));
    }

    /**
     * Zero-fill skeleton. Buckets start at `from` and stop at `effectiveTo()`,
     * so days after now are never emitted.
     *
     * @return list<array{key: string, label: string, partial: bool}>
     */
    public function bucketKeys(): array
    {
        return $this->keysForUnit($this->bucketUnit());
    }

    /**
     * ISO-week skeleton (Monday keys), used by weekly-active style series
     * regardless of the automatic bucket size.
     *
     * @return list<array{key: string, label: string, partial: bool}>
     */
    public function weekKeys(): array
    {
        return $this->keysForUnit('week');
    }

    /**
     * @param  'day'|'week'|'month'  $unit
     * @return list<array{key: string, label: string, partial: bool}>
     */
    private function keysForUnit(string $unit): array
    {
        $end = $this->effectiveTo();
        $keys = [];

        if ($end->lessThanOrEqualTo($this->from)) {
            return $keys;
        }

        $start = CarbonImmutable::parse($this->from->toDateString(), 'UTC');
        $cursorDate = match ($unit) {
            'day' => $start,
            'week' => $start->startOfWeek(CarbonImmutable::MONDAY),
            default => CarbonImmutable::parse($this->from->format('Y-m-01'), 'UTC'),
        };
        $endDate = CarbonImmutable::parse($end->toDateString(), 'UTC');

        while ($cursorDate->lessThanOrEqualTo($endDate)) {
            $next = match ($unit) {
                'day' => $cursorDate->addDay(),
                'week' => $cursorDate->addWeek(),
                default => $cursorDate->addMonthNoOverflow(),
            };
            $bucketStart = CarbonImmutable::createFromFormat('!Y-m-d', $cursorDate->toDateString(), $this->timezone);

            if ($bucketStart->greaterThanOrEqualTo($end)) {
                break;
            }

            $nextStart = CarbonImmutable::createFromFormat('!Y-m-d', $next->toDateString(), $this->timezone);

            $keys[] = [
                'key' => $cursorDate->format($unit === 'month' ? 'Y-m' : 'Y-m-d'),
                'label' => $cursorDate->format($unit === 'month' ? 'M Y' : 'M j'),
                'partial' => $nextStart->greaterThan($end),
            ];

            $cursorDate = $next;
        }

        return $keys;
    }

    /** Bucket key a practice date (Y-m-d) falls in, or null when outside the skeleton. */
    public function bucketKeyForDate(string $date): ?string
    {
        $day = CarbonImmutable::parse($date, 'UTC');
        $key = match ($this->bucketUnit()) {
            'day' => $day->format('Y-m-d'),
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d'),
            default => $day->format('Y-m'),
        };

        return in_array($key, array_column($this->bucketKeys(), 'key'), true) ? $key : null;
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            'preset' => $this->preset,
            'from' => $this->from->toIso8601String(),
            'to' => $this->to->toIso8601String(),
            'previous_from' => $this->previousFrom->toIso8601String(),
            'previous_to' => $this->previousTo->toIso8601String(),
            'compare' => $this->compare,
            'plan_id' => $this->planId,
            'therapist_id' => $this->therapistId,
            'timezone' => $this->timezone,
            'storage_timezone' => $this->storageTimezone,
        ], JSON_THROW_ON_ERROR));
    }
}
