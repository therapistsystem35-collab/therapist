<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Models\SubscriptionPlan;

final class SubscriptionPlanAuditSerializer
{
    /**
     * Normalized snapshot for audit_logs JSON columns.
     *
     * @return array<string, mixed>
     */
    public static function serialize(SubscriptionPlan $plan): array
    {
        return [
            'id' => (int) $plan->getKey(),
            'name' => (string) $plan->name,
            'price' => (float) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'desc' => $plan->desc !== null ? (string) $plan->desc : null,
            'is_active' => (bool) $plan->is_active,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'is_free_trial' => (bool) $plan->is_free_trial,
            'created_at' => $plan->created_at?->toAtomString(),
            'updated_at' => $plan->updated_at?->toAtomString(),
        ];
    }
}
