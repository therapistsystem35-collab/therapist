<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\DTO;

final class DeviceSessionData
{
    public function __construct(
        public readonly int $id,
        public readonly ?string $browserName,
        public readonly ?string $osName,
        public readonly bool $isCurrent,
        public readonly bool $isRevocable,
    ) {}

    public function label(): string
    {
        $browser = $this->browserName ?? 'Unknown browser';
        $os = $this->osName ?? 'Unknown OS';

        return "{$browser} on {$os}";
    }
}
