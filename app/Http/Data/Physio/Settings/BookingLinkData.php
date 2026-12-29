<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** The therapist's public booking link, and the same link shortened for reading. */
final class BookingLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $display,
    ) {}
}
