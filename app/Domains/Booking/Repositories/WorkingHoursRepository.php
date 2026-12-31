<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingWorkingHours;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WorkingHoursRepository
{
    /**
     * Ranges for one location as `[weekday => list<{start: 'HH:MM', end: 'HH:MM'}>]`,
     * each weekday sorted by start time.
     *
     * @return array<int, list<array{start: string, end: string}>>
     */
    public function rangesForLocation(int $therapistUserId, int $locationId): array
    {
        $out = [];

        BookingWorkingHours::query()
            ->where('therapist_id', $therapistUserId)
            ->where('therapist_location_id', $locationId)
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get()
            ->each(function (BookingWorkingHours $row) use (&$out): void {
                $out[(int) $row->weekday][] = [
                    'start' => substr((string) $row->start_time, 0, 5),
                    'end' => substr((string) $row->end_time, 0, 5),
                ];
            });

        return $out;
    }

    /**
     * Location ids of this therapist that have at least one range.
     *
     * @return Collection<int, int>
     */
    public function locationIdsWithHours(int $therapistUserId): Collection
    {
        return BookingWorkingHours::query()
            ->where('therapist_id', $therapistUserId)
            ->distinct()
            ->pluck('therapist_location_id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * Replaces every range of one location with the given set.
     *
     * @param  array<int, list<array{start: string, end: string}>>  $ranges
     */
    public function replaceForLocation(int $therapistUserId, int $locationId, array $ranges): void
    {
        DB::transaction(function () use ($therapistUserId, $locationId, $ranges): void {
            BookingWorkingHours::query()
                ->where('therapist_id', $therapistUserId)
                ->where('therapist_location_id', $locationId)
                ->delete();

            // One INSERT for the whole week. The model has no events, and insert() skips Eloquent, so the
            // timestamps are written here.
            $now = now();
            $rows = [];
            foreach ($ranges as $weekday => $dayRanges) {
                foreach ($dayRanges as $range) {
                    $rows[] = [
                        'therapist_id' => $therapistUserId,
                        'therapist_location_id' => $locationId,
                        'weekday' => (int) $weekday,
                        'start_time' => $range['start'].':00',
                        'end_time' => $range['end'].':00',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if ($rows !== []) {
                BookingWorkingHours::query()->insert($rows);
            }
        });
    }
}
