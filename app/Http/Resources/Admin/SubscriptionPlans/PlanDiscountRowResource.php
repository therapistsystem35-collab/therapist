<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One discount row on the admin plan details page.
 *
 * @mixin DiscountSubscriptionPlan
 */
final class PlanDiscountRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DiscountSubscriptionPlan $discount */
        $discount = $this->resource;
        $type = $discount->discount_type instanceof DiscountType
            ? $discount->discount_type
            : DiscountType::tryFrom((string) $discount->discount_type);

        return [
            'id' => EncryptedId::encode((int) $discount->getKey()),
            'type' => $type?->value ?? (string) $discount->discount_type,
            'type_label' => $type?->label() ?? (string) $discount->discount_type,
            'value' => SubscriptionPlanLabels::discountValue($type, (float) $discount->discount_value),
            'is_active' => (bool) $discount->is_active,
            'status_label' => $discount->is_active ? 'Active' : 'Inactive',
            'billing_periods' => SubscriptionPlanLabels::discountBillingPeriods($discount),
            'expiry_date' => $discount->expiry_date?->format('Y-m-d') ?? 'No expiry',
            'is_expired' => PlanDiscountActivation::isExpired($discount),
            'created_at' => $discount->created_at?->format('Y-m-d H:i') ?? '—',
        ];
    }
}
