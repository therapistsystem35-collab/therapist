<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** One tab of the physio settings page. */
final class SettingsTabData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public string $hint,
    ) {}
}
