<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Models\BookingWorkingHours;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WorkingHoursRepository implements IWorkingHoursRepository
{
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

    public function locationIdsWithHours(int $therapistUserId): Collection
    {
        return BookingWorkingHours::query()
            ->where('therapist_id', $therapistUserId)
            ->distinct()
            ->pluck('therapist_location_id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    public function replaceForLocation(int $therapistUserId, int $locationId, array $ranges): void
    {
        DB::transaction(function () use ($therapistUserId, $locationId, $ranges): void {
            BookingWorkingHours::query()
                ->where('therapist_id', $therapistUserId)
                ->where('therapist_location_id', $locationId)
                ->delete();

            foreach ($ranges as $weekday => $dayRanges) {
                foreach ($dayRanges as $range) {
                    BookingWorkingHours::query()->create([
                        'therapist_id' => $therapistUserId,
                        'therapist_location_id' => $locationId,
                        'weekday' => $weekday,
                        'start_time' => $range['start'].':00',
                        'end_time' => $range['end'].':00',
                    ]);
                }
            }
        });
    }
}
