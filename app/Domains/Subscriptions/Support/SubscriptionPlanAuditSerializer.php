<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\BillingCycle;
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
        $cycle = $plan->billing_cycle;
        $billingCycle = $cycle instanceof BillingCycle ? $cycle->value : (string) $cycle;

        return [
            'id' => (int) $plan->getKey(),
            'name' => (string) $plan->name,
            'price' => (float) $plan->price,
            'currency' => (string) ($plan->currency ?? 'USD'),
            'billing_cycle' => $billingCycle,
            'max_patients' => (int) $plan->max_patients,
            'max_documents' => (int) $plan->max_documents,
            'max_templates' => (int) $plan->max_templates,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'max_workout_sessions_per_month' => (int) $plan->max_workout_sessions_per_month,
            'desc' => $plan->desc !== null ? (string) $plan->desc : null,
            'is_active' => (bool) $plan->is_active,
            'sort_order' => (int) $plan->sort_order,
            'created_at' => $plan->created_at?->toAtomString(),
            'updated_at' => $plan->updated_at?->toAtomString(),
        ];
    }
}
