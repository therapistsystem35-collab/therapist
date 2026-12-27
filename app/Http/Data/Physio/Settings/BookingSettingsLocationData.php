<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A location on the booking tab: whether it is offered, and its own values (null means the clinic-wide setting). */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingSettingsLocationData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $address,
        public bool $offered,
        public int $capacity,
        public ?int $newDurationMin,
        public ?int $returningDurationMin,
        public ?int $minNoticeHours,
        public ?int $dailyCap,
    ) {}
}
