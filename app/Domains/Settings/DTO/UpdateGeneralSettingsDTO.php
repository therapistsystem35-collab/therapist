<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

final class UpdateGeneralSettingsDTO
{
    public function __construct(
        public readonly bool $maintenanceMode,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            maintenanceMode: (bool) ($data['maintenance_mode'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'maintenance_mode' => $this->maintenanceMode,
        ];
    }
}
