<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

/**
 * Admin plan / addon form mapping (GB↔MB, row payloads, duration/features normalize).
 * Pages validate + authorize; this owns presentation shaping only.
 */
final class SubscriptionPlanFormMapper
{
    /**
     * @return list<string>
     */
    public static function billingPeriodFieldNames(): array
    {
        return SubscriptionPlanFieldGuard::billingPeriodFieldNames();
    }

    /**
     * @return array<string, bool>
     */
    public static function billingPeriodDefaults(): array
    {
        return [
            'has_1_month' => false,
            'has_12_month' => false,
        ];
    }

    /**
     * Shared numeric / textual constraints for UI hints and Livewire/JS validators.
     *
     * @return array<string, int|float|string>
     */
    public static function planFieldConstraints(): array
    {
        return SubscriptionPlanFieldGuard::constraints();
    }

    /**
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function featuresToEditFormData(?array $features): array
    {
        return SubscriptionPlanFeatureCatalog::normalizeForForm($features);
    }

    /**
     * @return array<string, mixed>
     */
    public static function planToEditFormData(SubscriptionPlan $plan): array
    {
        return [
            'plan_id' => (int) $plan->id,
            'name' => (string) $plan->name,
            'price' => (string) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_gb' => SubscriptionPlanFieldGuard::mbToFormGb((int) $plan->max_storage_mb),
            'desc' => (string) ($plan->desc ?? ''),
            'is_active' => (bool) $plan->is_active,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'features' => self::featuresToEditFormData($plan->features),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function planToRowPayload(SubscriptionPlan $plan): array
    {
        $data = self::planToEditFormData($plan);

        return [
            'id' => $data['plan_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'max_patients' => $data['max_patients'],
            'max_storage_gb' => $data['max_storage_gb'],
            'desc' => $data['desc'],
            'is_active' => $data['is_active'],
            'has_1_month' => $data['has_1_month'],
            'has_12_month' => $data['has_12_month'],
            'duration_days' => $data['duration_days'],
            'features' => $data['features'],
        ];
    }

    /**
     * Convert form GB fields to persistence MB before DTO mapping.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeStorageFields(array $data): array
    {
        if (array_key_exists('max_storage_gb', $data)) {
            $data['max_storage_mb'] = SubscriptionPlanFieldGuard::formGbToMb((int) $data['max_storage_gb']);
            unset($data['max_storage_gb']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function addonToRowPayload(AddonCatalog $addon): array
    {
        return [
            'id' => (int) $addon->id,
            'addon_key' => (string) $addon->addon_key,
            'name' => (string) $addon->name,
            'price' => (string) $addon->price,
            'is_active' => (bool) $addon->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function addonToEditFormData(AddonCatalog $addon): array
    {
        return [
            'catalog_id' => (int) $addon->id,
            'price' => (string) $addon->price,
            'is_active' => (bool) $addon->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function durationDaysFieldDefaults(): array
    {
        return [
            'duration_days' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeDurationDaysFields(array $data): array
    {
        if (! array_key_exists('duration_days', $data) || $data['duration_days'] === '' || (int) $data['duration_days'] <= 0) {
            $data['duration_days'] = null;
        } else {
            $data['duration_days'] = (int) $data['duration_days'];
        }

        unset($data['extra_days'], $data['extra_days_notes'], $data['therapist_profile_id'], $data['therapist_label']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFeaturesFields(array $data): array
    {
        if (! array_key_exists('features', $data)) {
            return $data;
        }

        $data['features'] = self::featuresToEditFormData(
            is_array($data['features']) ? $data['features'] : null,
        );

        return $data;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function durationDaysRulesFor(string $prefix): array
    {
        $c = self::planFieldConstraints();

        return [
            $prefix.'.duration_days' => [
                'nullable',
                'integer',
                'min:'.$c['duration_days_min'],
                'max:'.$c['duration_days_max'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function durationDaysMessagesFor(string $prefix): array
    {
        return [
            $prefix.'.duration_days.integer' => 'Duration in days must be a whole number.',
            $prefix.'.duration_days.min' => 'Duration in days must be at least 1.',
            $prefix.'.duration_days.max' => 'Duration in days cannot exceed 1000.',
        ];
    }
}
