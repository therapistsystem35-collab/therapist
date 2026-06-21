<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final class UpdateDiscountStatusDTO
{
    public function __construct(
        public readonly int $discountId,
        public readonly bool $isActive,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            discountId: (int) $data['discount_id'],
            isActive: (bool) $data['is_active'],
        );
    }
}
