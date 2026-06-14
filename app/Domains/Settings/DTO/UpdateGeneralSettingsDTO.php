<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

final class UpdateGeneralSettingsDTO
{
    public function __construct(
        public readonly string $timeZone,
        public readonly int $sessionTimeout,
        public readonly bool $maintenanceMode,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            timeZone: trim((string) ($data['time_zone'] ?? 'UTC')),
            sessionTimeout: (int) ($data['session_timeout'] ?? 30),
            maintenanceMode: (bool) ($data['maintenance_mode'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'time_zone' => $this->timeZone,
            'session_timeout' => $this->sessionTimeout,
            'maintenance_mode' => $this->maintenanceMode,
        ];
    }
}
