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
        public readonly bool $has1Month,
        public readonly bool $has3Month,
        public readonly bool $has6Month,
        public readonly bool $has12Month,
        public readonly ?int $durationDays = null,
        public readonly ?array $features = null,
    ) {}

    public static function fromArray(array $data): self
    {
        $rawDurationDays = $data['duration_days'] ?? $data['extra_days'] ?? null;
        $durationDays = ($rawDurationDays === null || $rawDurationDays === '')
            ? null
            : (int) $rawDurationDays;

        $features = null;
        if (array_key_exists('features', $data)) {
            $features = is_array($data['features']) ? $data['features'] : null;
        }

        return new self(
            name: trim((string) $data['name']),
            price: (float) $data['price'],
            maxPatients: (int) ($data['max_patients'] ?? 100),
            maxStorageMb: (int) ($data['max_storage_mb'] ?? 1024),
            desc: isset($data['desc']) && $data['desc'] !== '' ? (string) $data['desc'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
            has1Month: (bool) ($data['has_1_month'] ?? false),
            has3Month: (bool) ($data['has_3_month'] ?? false),
            has6Month: (bool) ($data['has_6_month'] ?? false),
            has12Month: (bool) ($data['has_12_month'] ?? false),
            durationDays: ($durationDays !== null && $durationDays > 0) ? $durationDays : null,
            features: $features,
        );
    }

    public function toArray(): array
    {
        $payload = [
            'name' => $this->name,
            'price' => $this->price,
            'max_patients' => $this->maxPatients,
            'max_storage_mb' => $this->maxStorageMb,
            'desc' => $this->desc,
            'is_active' => $this->isActive,
            'has_1_month' => $this->has1Month,
            'has_3_month' => $this->has3Month,
            'has_6_month' => $this->has6Month,
            'has_12_month' => $this->has12Month,
            'duration_days' => $this->durationDays,
        ];

        if ($this->features !== null) {
            $payload['features'] = $this->features;
        }

        return $payload;
    }
}
