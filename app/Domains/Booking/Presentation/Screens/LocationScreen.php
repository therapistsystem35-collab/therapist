<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingNextAvailable;
use Carbon\CarbonImmutable;

/**
 * Step 2: the offered locations, each with its next free time for the patient's type.
 */
final class LocationScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, BookingPatientType $type): array
    {
        $today = CarbonImmutable::now($flow->zone)->toDateString();
        $rows = $this->pages->offeredLocations($flow->therapistId, $type);
        $nextKey = fn (array $row): string => $row['nextDate'].' '.$row['nextTime'];
        $timed = collect($rows)->filter(fn (array $row): bool => $row['nextDate'] !== null);
        $soonest = $timed->sortBy($nextKey)->first();

        return [
            // Marked "Soonest" when the locations differ; a tie (same day and time) marks nothing.
            'soonestId' => $soonest !== null && $timed->filter(fn (array $row): bool => $nextKey($row) === $nextKey($soonest))->count() === 1 ? (int) $soonest['location']->id : null,
            'slug' => $flow->slug,
            'progress' => $this->parts->progress($flow, 'location'),
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'rows' => array_map(fn (array $row): array => [
                'location' => BookingScreenParts::place($row['location']),
                'nextDate' => $row['nextDate'],
                'nextTime' => $row['nextTime'],
                'nextText' => $row['nextDate'] !== null ? BookingNextAvailable::when($row['nextDate'], (string) $row['nextTime'], $today) : null,
            ], $rows),
            'directions' => collect($rows)->mapWithKeys(fn (array $row): array => [$row['location']->id => $this->pages->directionsUrl($row['location'])])->all(),
            'selected' => $flow->state->locationId(),
            ...BookingScreenParts::closing($flow->therapist, $this->headers->auto($flow->therapist)),
        ];
    }
}
