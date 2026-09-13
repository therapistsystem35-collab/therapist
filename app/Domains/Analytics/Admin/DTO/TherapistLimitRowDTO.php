<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class TherapistLimitRowDTO
{
    public function __construct(
        public int $profileId,
        public string $name,
        public float $storagePercent,
        public string $storageLabel,
        public ?string $subscriptionEndsAt,
        public string $limitType,
        public string $limitTypeLabel,
    ) {}

    /**
     * @return array<string, int|string|float|null>
     */
    public function toArray(): array
    {
        return [
            'profile_id' => $this->profileId,
            'name' => $this->name,
            'storage_percent' => $this->storagePercent,
            'storage_label' => $this->storageLabel,
            'subscription_ends_at' => $this->subscriptionEndsAt,
            'limit_type' => $this->limitType,
            'limit_type_label' => $this->limitTypeLabel,
        ];
    }
}
