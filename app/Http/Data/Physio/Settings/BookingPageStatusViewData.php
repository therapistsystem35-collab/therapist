<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The booking link's status line on the settings tab (BookingPageStatusData::for). */
#[MapName(SnakeCaseMapper::class)]
final class BookingPageStatusViewData extends Data
{
    public function __construct(
        /** A BookingOpenStatus value. */
        public string $state,
        /** success, warning or danger */
        public string $tone,
        public string $text,
        public ?string $linkLabel,
        public string $monthLine,
        public BookingMonthStatsData $month,
        /** The link takes no new requests while many are waiting. */
        public bool $paused,
        public ?string $nextAvailable,
    ) {}
}
