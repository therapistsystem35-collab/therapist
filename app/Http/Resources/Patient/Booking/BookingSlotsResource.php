<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Booking;

use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\Support\BookingPatientDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The free times of one day with the visit length and the practice time zone. No slots: an empty zone and 0.
 *
 * @property list<SlotData> $resource
 */
final class BookingSlotsResource extends JsonResource
{
    /**
     * @param  list<SlotData>  $slots
     */
    public function __construct(array $slots)
    {
        parent::__construct($slots);
    }

    /**
     * @return array{zone: string, duration: int, slots: list<array{start: string, label: string}>}
     */
    public function toArray(Request $request): array
    {
        $last = $this->resource === [] ? null : $this->resource[array_key_last($this->resource)];

        return [
            'zone' => $last?->zoneLabel ?? '',
            'duration' => $last?->durationMin ?? 0,
            'slots' => array_map(static fn (SlotData $slot): array => [
                'start' => $slot->startTime,
                'label' => BookingPatientDate::time($slot->startTime),
            ], $this->resource),
        ];
    }
}
