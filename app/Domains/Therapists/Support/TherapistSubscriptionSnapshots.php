<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

/**
 * Shared plan/discount JSON snapshots for Admin therapist create/update provisioning.
 * Allowed Therapists↔Subscriptions orchestrator helper (Phase 6 cross-domain plan).
 */
final class TherapistSubscriptionSnapshots
{
    /**
     * @return array<string, mixed>
     */
    public static function plan(SubscriptionPlan $plan): array
    {
        return [
            'id' => (int) $plan->id,
            'name' => $plan->name,
            'price' => (float) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'is_free_trial' => (bool) $plan->is_free_trial,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function discount(DiscountSubscriptionPlan $discount): array
    {
        return [
            'id' => (int) $discount->id,
            'discount_type' => $discount->discount_type instanceof DiscountType
                ? $discount->discount_type->value
                : (string) $discount->discount_type,
            'discount_value' => (float) $discount->discount_value,
            'is_active' => (bool) $discount->is_active,
            'expiry_date' => $discount->expiry_date?->format('Y-m-d'),
            'has_1_month' => (bool) $discount->has_1_month,
            'has_12_month' => (bool) $discount->has_12_month,
        ];
    }
}
