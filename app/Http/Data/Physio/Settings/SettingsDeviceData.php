<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A signed-in device on the security tab. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SettingsDeviceData extends Data
{
    public function __construct(
        public string $id,
        public string $label,
        public bool $isCurrent,
        public bool $isRevocable,
    ) {}

    public static function forDevice(DeviceSessionData $device): self
    {
        return new self(
            id: EncryptedId::encode($device->id),
            label: $device->label(),
            isCurrent: $device->isCurrent,
            isRevocable: $device->isRevocable,
        );
    }
}
