<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use Illuminate\Support\Collection;

interface IWorkingHoursRepository
{
    /**
     * Ranges for one location as `[weekday => list<{start: 'HH:MM', end: 'HH:MM'}>]`,
     * each weekday sorted by start time.
     *
     * @return array<int, list<array{start: string, end: string}>>
     */
    public function rangesForLocation(int $therapistUserId, int $locationId): array;

    /**
     * Location ids of this therapist that have at least one range.
     *
     * @return Collection<int, int>
     */
    public function locationIdsWithHours(int $therapistUserId): Collection;

    /**
     * Replaces every range of one location with the given set.
     *
     * @param  array<int, list<array{start: string, end: string}>>  $ranges
     */
    public function replaceForLocation(int $therapistUserId, int $locationId, array $ranges): void;
}
