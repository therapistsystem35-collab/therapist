<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** The upcoming time-off blocks, after one is added or removed. */
final class BookingBlocksData extends Data
{
    /**
     * @param  list<BookingBlockData>  $blocks
     */
    public function __construct(
        public array $blocks,
    ) {}
}
