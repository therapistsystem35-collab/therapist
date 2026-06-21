<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final class CreateDiscountSubscriptionPlanDTO
{
    public function __construct(
        public readonly int $subscriptionPlanId,
        public readonly string $discountType,
        public readonly float $discountValue,
        public readonly bool $isActive,
        public readonly ?string $expiryDate,
        public readonly bool $has1Month,
        public readonly bool $has3Month,
        public readonly bool $has6Month,
        public readonly bool $has12Month,
    ) {}

    public static function fromArray(array $data): self
    {
        $expiry = $data['expiry_date'] ?? null;

        return new self(
            subscriptionPlanId: (int) $data['subscription_plan_id'],
            discountType: (string) $data['discount_type'],
            discountValue: (float) $data['discount_value'],
            isActive: (bool) ($data['is_active'] ?? true),
            expiryDate: is_string($expiry) && $expiry !== '' ? $expiry : null,
            has1Month: (bool) ($data['has_1_month'] ?? false),
            has3Month: (bool) ($data['has_3_month'] ?? false),
            has6Month: (bool) ($data['has_6_month'] ?? false),
            has12Month: (bool) ($data['has_12_month'] ?? false),
        );
    }

    public function toArray(): array
    {
        return [
            'subscription_plan_id' => $this->subscriptionPlanId,
            'discount_type' => $this->discountType,
            'discount_value' => $this->discountValue,
            'is_active' => $this->isActive,
            'expiry_date' => $this->expiryDate,
            'has_1_month' => $this->has1Month,
            'has_3_month' => $this->has3Month,
            'has_6_month' => $this->has6Month,
            'has_12_month' => $this->has12Month,
        ];
    }
}
