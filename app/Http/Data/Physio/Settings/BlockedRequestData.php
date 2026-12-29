<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** A waiting booking request that falls inside a time-off block being added. */
final class BlockedRequestData extends Data
{
    public function __construct(
        public string $id,
        public string $date,
        public string $time,
        public string $patient,
    ) {}
}
