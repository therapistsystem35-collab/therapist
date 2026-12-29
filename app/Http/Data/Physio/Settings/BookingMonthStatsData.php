<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * The month's link numbers: `visits` are unique people, `waiting` pending requests, `declined` rejected or
 * expired; `conversion` is a whole percent, null below 20 visitors.
 */
final class BookingMonthStatsData extends Data
{
    /**
     * @param  list<BookingMonthSourceData>  $sources
     */
    public function __construct(
        public int $visits,
        public int $bookings,
        public int $waiting,
        public int $declined,
        public ?int $conversion,
        #[DataCollectionOf(BookingMonthSourceData::class)]
        public array $sources,
    ) {}
}
