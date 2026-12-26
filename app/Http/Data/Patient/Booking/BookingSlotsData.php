<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\Support\BookingPatientDate;
use Spatie\LaravelData\Data;

/** GET /api/patient/booking/slots: the free times of one day, the session length and the zone they are in. */
final class BookingSlotsData extends Data
{
    /**
     * @param  list<BookingSlotData>  $slots
     */
    public function __construct(
        public string $zone,
        public int $duration,
        public array $slots,
    ) {}

    /**
     * @param  list<SlotData>  $slots
     */
    public static function forSlots(array $slots): self
    {
        if ($slots === []) {
            return new self(zone: '', duration: 0, slots: []);
        }

        $last = $slots[array_key_last($slots)];

        return new self(
            zone: $last->zoneLabel,
            duration: $last->durationMin,
            slots: array_map(static fn (SlotData $slot): BookingSlotData => new BookingSlotData(
                start: $slot->startTime,
                label: BookingPatientDate::time($slot->startTime),
            ), $slots),
        );
    }
}
