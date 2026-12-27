<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Data;

/** GET /api/physio/settings/devices: the signed-in devices. */
final class SettingsDevicesData extends Data
{
    /**
     * @param  list<SettingsDeviceData>  $devices
     */
    public function __construct(
        public array $devices,
    ) {}
}
