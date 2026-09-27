<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Analytics metric catalogue change (Block D):
 * - removed from every plan: the case severity chart was cut, the status donut
 *   was folded into the always-on appointments chart, and the inactive-patients
 *   list was cut as a near-duplicate of "mid-treatment, nothing booked"
 * - added to Basic plan rows: the new query-only metrics, including the rebuilt
 *   body-areas panel (case_body_areas returns under the same key it had before
 *   the leaky join was removed)
 * Existing metric lists are edited in place, never overwritten.
 */
return new class extends Migration
{
    private const array REMOVED = ['case_severity', 'session_status_breakdown', 'inactive_patients_list'];

    private const array ADDED_TO_BASIC = [
        'unbooked_patients_list',
        'no_show_by_slot',
        'booking_lead_time',
        'exercise_library_usage',
        'case_body_areas',
    ];

    public function up(): void
    {
        $this->rewriteMetrics(static function (array $metrics, string $name): array {
            $metrics = array_values(array_diff($metrics, self::REMOVED));

            if ($name === SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME) {
                foreach (self::ADDED_TO_BASIC as $key) {
                    if (! in_array($key, $metrics, true)) {
                        $metrics[] = $key;
                    }
                }
            }

            return $metrics;
        });
    }

    public function down(): void
    {
        // Removed metrics no longer exist in code; only the Basic additions are reverted.
        $this->rewriteMetrics(static fn (array $metrics, string $name): array => $name === SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME
            ? array_values(array_diff($metrics, self::ADDED_TO_BASIC))
            : $metrics);
    }

    /**
     * @param  callable(list<string>, string): list<string>  $rewrite
     */
    private function rewriteMetrics(callable $rewrite): void
    {
        $plans = DB::table('subscription_plans')
            ->whereNotNull('features')
            ->get(['id', 'name', 'features']);

        foreach ($plans as $plan) {
            $features = json_decode((string) $plan->features, true);

            if (! is_array($features)) {
                continue;
            }

            $features['analytics_metrics'] = $rewrite(
                array_values($features['analytics_metrics'] ?? []),
                (string) $plan->name,
            );

            DB::table('subscription_plans')
                ->where('id', $plan->id)
                ->update(['features' => json_encode($features, JSON_THROW_ON_ERROR)]);

            Cache::forget(FeatureAccessService::planFeaturesCacheKey((int) $plan->id));
        }
    }
};
