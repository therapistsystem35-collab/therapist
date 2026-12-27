<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** Visitors of the booking link from one source this month. */
final class BookingMonthSourceData extends Data
{
    public function __construct(
        /** instagram, facebook or direct (direct includes WhatsApp and QR) */
        public string $key,
        public int $visits,
    ) {}
}
