<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** A map pin, as the strings the location form edits. */
final class LocationCoordinatesData extends Data
{
    public function __construct(
        public string $latitude,
        public string $longitude,
    ) {}
}
