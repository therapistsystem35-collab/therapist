<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in devices of the Security tab: `{devices}`. Also the answer of a device sign-out.
 */
final class SettingsDevicesResource extends JsonResource
{
    /**
     * @param  list<DeviceSessionData>  $devices
     */
    public function __construct(array $devices)
    {
        parent::__construct($devices);
    }

    /**
     * @return array{devices: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        /** @var list<DeviceSessionData> $devices */
        $devices = $this->resource;

        return ['devices' => self::rows($devices)];
    }

    /**
     * @param  list<DeviceSessionData>  $devices
     * @return list<array{id: string, label: string, is_current: bool, is_revocable: bool}>
     */
    public static function rows(array $devices): array
    {
        return array_map(static fn (DeviceSessionData $device): array => [
            'id' => EncryptedId::encode($device->id),
            'label' => $device->label(),
            'is_current' => $device->isCurrent,
            'is_revocable' => $device->isRevocable,
        ], $devices);
    }
}
