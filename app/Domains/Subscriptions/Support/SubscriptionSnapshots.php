<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

/**
 * The plan and discount JSON stored on a subscription row (plan_json, discount_json).
 * plan() is the admin provisioning shape; checkoutPlan() is the self-service and Whish checkout shape.
 */
final class SubscriptionSnapshots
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
     * The plan snapshot without the admin-only duration_days and is_free_trial keys.
     *
     * @return array<string, mixed>
     */
    public static function checkoutPlan(SubscriptionPlan $plan): array
    {
        return array_diff_key(self::plan($plan), array_flip(['duration_days', 'is_free_trial']));
    }

    /**
     * @return array<string, mixed>
     */
    public static function discount(DiscountSubscriptionPlan $discount): array
    {
        return [
            'id' => (int) $discount->id,
            'discount_type' => $discount->discount_type->value,
            'discount_value' => (float) $discount->discount_value,
            'is_active' => (bool) $discount->is_active,
            'expiry_date' => $discount->expiry_date?->format('Y-m-d'),
            'has_1_month' => (bool) $discount->has_1_month,
            'has_12_month' => (bool) $discount->has_12_month,
        ];
    }
}
