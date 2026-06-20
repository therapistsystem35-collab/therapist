<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final class CreateSubscriptionPlanDTO
{
    public function __construct(
        public readonly string $name,
        public readonly float $price,
        public readonly int $maxPatients,
        public readonly int $maxStorageMb,
        public readonly ?string $desc,
        public readonly bool $isActive,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: trim((string) $data['name']),
            price: (float) $data['price'],
            maxPatients: (int) ($data['max_patients'] ?? 100),
            maxStorageMb: (int) ($data['max_storage_mb'] ?? 1024),
            desc: isset($data['desc']) && $data['desc'] !== '' ? (string) $data['desc'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'price' => $this->price,
            'max_patients' => $this->maxPatients,
            'max_storage_mb' => $this->maxStorageMb,
            'desc' => $this->desc,
            'is_active' => $this->isActive,
        ];
    }
}
