<?php

declare(strict_types=1);

namespace App\Domains\Devices\DTO;

use Carbon\Carbon;

final class DeviceSessionData
{
    public function __construct(
        public readonly int $id,
        public readonly ?string $browserName,
        public readonly ?string $osName,
        public readonly ?string $ipAddressMasked,
        public readonly ?Carbon $lastSeenAt,
        public readonly bool $isCurrent,
        public readonly bool $isRevocable,
        public readonly bool $isActive,
    ) {}

    public function label(): string
    {
        $browser = $this->browserName ?? 'Unknown browser';
        $os = $this->osName ?? 'Unknown OS';

        return "{$browser} on {$os}";
    }
}
