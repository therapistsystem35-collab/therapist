<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class CreateBookingBlockData
{
    public const string KIND_FULL_DAY = 'full_day';

    public const string KIND_RANGE = 'range';

    public const string KIND_PARTIAL = 'partial';

    public function __construct(
        public string $kind,
        public string $startDate,
        public ?string $endDate,
        public ?string $startTime,
        public ?string $endTime,
        public mixed $locationId,
        public ?string $label,
    ) {}
}
