<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A discount on the plan. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PlanDiscountRowData extends Data
{
    public function __construct(
        public string $id,
        public string $type,
        public string $typeLabel,
        public string $value,
        public bool $isActive,
        public string $statusLabel,
        public string $billingPeriods,
        /** Y-m-d, or "No expiry" */
        public string $expiryDate,
        public bool $isExpired,
        public string $createdAt,
    ) {}

    public static function forDiscount(DiscountSubscriptionPlan $discount): self
    {
        $type = $discount->discount_type;

        return new self(
            id: EncryptedId::encode((int) $discount->getKey()),
            type: $type->value,
            typeLabel: $type->label(),
            value: SubscriptionPlanLabels::discountValue($type, (float) $discount->discount_value),
            isActive: (bool) $discount->is_active,
            statusLabel: $discount->is_active ? 'Active' : 'Inactive',
            billingPeriods: SubscriptionPlanLabels::discountBillingPeriods($discount),
            expiryDate: $discount->expiry_date?->format('Y-m-d') ?? 'No expiry',
            isExpired: PlanDiscountActivation::isExpired($discount),
            createdAt: $discount->created_at?->format('Y-m-d H:i') ?? '—',
        );
    }
}
