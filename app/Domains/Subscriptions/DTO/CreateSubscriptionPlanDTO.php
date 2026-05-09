<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

use App\Domains\Subscriptions\Enums\BillingCycle;

final class CreateSubscriptionPlanDTO
{
    public function __construct(
        public readonly string $name,
        public readonly float $price,
        public readonly string $currency,
        public readonly BillingCycle $billingCycle,
        public readonly int $maxPatients,
        public readonly int $maxDocuments,
        public readonly int $maxTemplates,
        public readonly int $maxStorageMb,
        public readonly int $maxWorkoutSessionsPerMonth,
        public readonly ?string $desc,
        public readonly bool $isActive,
        public readonly int $sortOrder,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: trim((string) $data['name']),
            price: (float) $data['price'],
            currency: strtoupper(trim((string) ($data['currency'] ?? 'USD'))),
            billingCycle: BillingCycle::from((string) $data['billing_cycle']),
            maxPatients: (int) ($data['max_patients'] ?? 100),
            maxDocuments: (int) ($data['max_documents'] ?? 1000),
            maxTemplates: (int) ($data['max_templates'] ?? 20),
            maxStorageMb: (int) ($data['max_storage_mb'] ?? 1024),
            maxWorkoutSessionsPerMonth: (int) ($data['max_workout_sessions_per_month'] ?? 1000),
            desc: isset($data['desc']) && $data['desc'] !== '' ? (string) $data['desc'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
            sortOrder: (int) ($data['sort_order'] ?? 0),
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'price' => $this->price,
            'currency' => $this->currency,
            'billing_cycle' => $this->billingCycle->value,
            'max_patients' => $this->maxPatients,
            'max_documents' => $this->maxDocuments,
            'max_templates' => $this->maxTemplates,
            'max_storage_mb' => $this->maxStorageMb,
            'max_workout_sessions_per_month' => $this->maxWorkoutSessionsPerMonth,
            'desc' => $this->desc,
            'is_active' => $this->isActive,
            'sort_order' => $this->sortOrder,
        ];
    }
}
