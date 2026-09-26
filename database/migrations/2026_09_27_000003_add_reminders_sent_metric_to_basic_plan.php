<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Grants the new `reminders_sent` analytics metric to existing Basic plan rows.
 * Appends to the stored metric list instead of overwriting it, so admin
 * customisations to the plan's features survive.
 */
return new class extends Migration
{
    private const string METRIC = 'reminders_sent';

    public function up(): void
    {
        $this->rewriteBasicPlanMetrics(static function (array $metrics): array {
            if (! in_array(self::METRIC, $metrics, true)) {
                $metrics[] = self::METRIC;
            }

            return $metrics;
        });
    }

    public function down(): void
    {
        $this->rewriteBasicPlanMetrics(static fn (array $metrics): array => array_values(array_filter(
            $metrics,
            static fn (mixed $key): bool => $key !== self::METRIC,
        )));
    }

    /**
     * @param  callable(list<string>): list<string>  $rewrite
     */
    private function rewriteBasicPlanMetrics(callable $rewrite): void
    {
        $plans = DB::table('subscription_plans')
            ->where('name', SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME)
            ->whereNotNull('features')
            ->get(['id', 'features']);

        foreach ($plans as $plan) {
            $features = json_decode((string) $plan->features, true);

            if (! is_array($features)) {
                continue;
            }

            $features['analytics_metrics'] = $rewrite(array_values($features['analytics_metrics'] ?? []));

            DB::table('subscription_plans')
                ->where('id', $plan->id)
                ->update(['features' => json_encode($features, JSON_THROW_ON_ERROR)]);

            Cache::forget(FeatureAccessService::planFeaturesCacheKey((int) $plan->id));
        }
    }
};
