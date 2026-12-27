<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlock;
use Closure;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A time-off block. `location_id` is null for a block on all locations. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingBlockData extends Data
{
    public function __construct(
        public string $id,
        public string $label,
        /** Y-m-d */
        public ?string $startDate,
        public ?string $endDate,
        /** H:i */
        public ?string $startTime,
        public ?string $endTime,
        public ?string $locationId,
    ) {}

    /**
     * @param  (Closure(int): string)|null  $encodeLocation  encodes a location id; EncryptedId::encode by default
     */
    public static function forBlock(BookingBlock $block, ?Closure $encodeLocation = null): self
    {
        $encodeLocation ??= EncryptedId::encode(...);

        return new self(
            id: EncryptedId::encode((int) $block->id),
            label: (string) ($block->label ?? ''),
            startDate: $block->start_date->toDateString(),
            endDate: $block->end_date->toDateString(),
            startTime: $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null,
            endTime: $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null,
            locationId: $block->therapist_location_id !== null ? $encodeLocation((int) $block->therapist_location_id) : null,
        );
    }
}
