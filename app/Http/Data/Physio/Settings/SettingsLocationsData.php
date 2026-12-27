<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** The practice locations, after one is saved or removed. */
final class SettingsLocationsData extends Data
{
    /**
     * @param  list<SettingsLocationData>  $locations
     */
    public function __construct(
        public array $locations,
    ) {}
}
