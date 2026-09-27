<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Plan restructure (Block E):
 * - every plan: document_exports_enabled = true where the key is absent
 *   (the lever exists, nothing is taken away in this release)
 * - Basic: gains clinical_pain_change
 * - Starter: gains unbooked_patients_list and session_busiest_days, together —
 *   the key insight needs both
 * - Free Trial (seeded row only, matched by name and is_free_trial): gains
 *   every analytics metric and automation; analytics exports stay off
 *
 * Stored lists are edited in place, never overwritten: keys an admin added
 * survive, and nothing already granted is removed.
 */
return new class extends Migration
{
    private const array STARTER_ADDED = ['unbooked_patients_list', 'session_busiest_days'];

    private const array BASIC_ADDED = ['clinical_pain_change'];

    public function up(): void
    {
        $this->rewrite(function (array $features, object $plan): array {
            $features['document_exports_enabled'] ??= true;
            $metrics = array_values($features['analytics_metrics'] ?? []);

            $added = match (true) {
                $this->isFreeTrial($plan) => SubscriptionPlanFeatureCatalog::analyticsMetricKeys(),
                $plan->name === SubscriptionPlanFeatureCatalog::STARTER_PLAN_NAME => self::STARTER_ADDED,
                $plan->name === SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME => self::BASIC_ADDED,
                default => [],
            };

            foreach ($added as $key) {
                if (! in_array($key, $metrics, true)) {
                    $metrics[] = $key;
                }
            }

            $features['analytics_metrics'] = $metrics;

            if ($this->isFreeTrial($plan)) {
                $features['automation_enabled'] = true;
            }

            return $features;
        });
    }

    public function down(): void
    {
        $this->rewrite(function (array $features, object $plan): array {
            // Absent reads as granted, so dropping the key restores prior behaviour.
            unset($features['document_exports_enabled']);

            $removed = match (true) {
                $this->isFreeTrial($plan) => array_values(array_diff(
                    SubscriptionPlanFeatureCatalog::analyticsMetricKeys(),
                    ['stat_cards', 'case_completion_rate'],
                )),
                $plan->name === SubscriptionPlanFeatureCatalog::STARTER_PLAN_NAME => self::STARTER_ADDED,
                $plan->name === SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME => self::BASIC_ADDED,
                default => [],
            };

            $features['analytics_metrics'] = array_values(array_diff($features['analytics_metrics'] ?? [], $removed));

            if ($this->isFreeTrial($plan)) {
                $features['automation_enabled'] = false;
            }

            return $features;
        });
    }

    private function isFreeTrial(object $plan): bool
    {
        return $plan->name === SubscriptionPlanFeatureCatalog::FREE_TRIAL_PLAN_NAME
            && (bool) $plan->is_free_trial;
    }

    /**
     * @param  callable(array<string, mixed>, object): array<string, mixed>  $rewrite
     */
    private function rewrite(callable $rewrite): void
    {
        $plans = DB::table('subscription_plans')
            ->whereNotNull('features')
            ->get(['id', 'name', 'is_free_trial', 'features']);

        foreach ($plans as $plan) {
            $features = json_decode((string) $plan->features, true);

            if (! is_array($features)) {
                continue;
            }

            DB::table('subscription_plans')
                ->where('id', $plan->id)
                ->update(['features' => json_encode($rewrite($features, $plan), JSON_THROW_ON_ERROR)]);

            Cache::forget(FeatureAccessService::planFeaturesCacheKey((int) $plan->id));
        }
    }
};
