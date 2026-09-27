<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Support\Facades\DB;

/*
 * 2026_09_27_000005_restructure_plan_feature_tiers edits stored feature lists
 * in place. These rows are in their pre-migration shape, some with admin
 * customisations the migration must not lose.
 */

function planRestructureMigration(): object
{
    return require base_path('database/migrations/2026_09_27_000005_restructure_plan_feature_tiers.php');
}

/**
 * @param  array<string, mixed>  $features
 */
function prePlan(string $name, array $features, bool $isFreeTrial = false): SubscriptionPlan
{
    $plan = SubscriptionPlan::factory()->create(['name' => $name, 'is_free_trial' => $isFreeTrial]);

    // Written raw, as the old code stored it — no document_exports_enabled key.
    DB::table('subscription_plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);

    return $plan;
}

it('brings the three seeded tiers to the target matrix', function (): void {
    $trial = prePlan('Free Trial', [
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => ['stat_cards', 'case_completion_rate'],
    ], isFreeTrial: true);
    $starter = prePlan('Starter', [
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => ['stat_cards', 'case_completion_rate'],
    ]);
    $basic = prePlan('Basic', [
        'automation_enabled' => true,
        'analytics_exports_enabled' => true,
        'analytics_metrics' => array_values(array_diff(
            SubscriptionPlanFeatureCatalog::analyticsMetricKeys(),
            ['clinical_pain_change'],
        )),
    ]);

    planRestructureMigration()->up();

    expect($trial->fresh()->features['analytics_metrics'])->toEqualCanonicalizing(SubscriptionPlanFeatureCatalog::analyticsMetricKeys())
        ->and($trial->fresh()->features['automation_enabled'])->toBeTrue()
        ->and($trial->fresh()->features['analytics_exports_enabled'])->toBeFalse()
        ->and($starter->fresh()->features['analytics_metrics'])->toEqualCanonicalizing([
            'stat_cards', 'case_completion_rate', 'unbooked_patients_list', 'session_busiest_days',
        ])
        ->and($basic->fresh()->hasAnalyticsMetric('clinical_pain_change'))->toBeTrue();

    foreach ([$trial, $starter, $basic] as $plan) {
        expect($plan->fresh()->features['document_exports_enabled'])->toBeTrue();
    }
});

it('keeps admin customisations and never removes a granted metric', function (): void {
    // An admin granted Starter peak hours and switched automation on.
    $starter = prePlan('Starter', [
        'automation_enabled' => true,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => ['stat_cards', 'session_peak_hours'],
    ]);
    // A custom plan the migration does not target, with document exports off.
    $custom = prePlan('Clinic Custom', [
        'automation_enabled' => false,
        'analytics_exports_enabled' => true,
        'document_exports_enabled' => false,
        'analytics_metrics' => ['no_show_by_slot'],
    ]);

    planRestructureMigration()->up();

    expect($starter->fresh()->features['automation_enabled'])->toBeTrue()
        ->and($starter->fresh()->features['analytics_metrics'])->toContain('session_peak_hours')
        ->and($starter->fresh()->features['analytics_metrics'])->toContain('unbooked_patients_list')
        ->and($custom->fresh()->features['analytics_metrics'])->toBe(['no_show_by_slot'])
        // An explicit admin "off" is kept; only a missing key is filled in.
        ->and($custom->fresh()->features['document_exports_enabled'])->toBeFalse();
});

it('is idempotent', function (): void {
    $starter = prePlan('Starter', [
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => ['stat_cards'],
    ]);

    planRestructureMigration()->up();
    $once = $starter->fresh()->features;
    planRestructureMigration()->up();

    expect($starter->fresh()->features)->toEqual($once);
});

it('only upgrades the seeded free trial, not a paid plan that happens to share its name', function (): void {
    $lookalike = prePlan('Free Trial', [
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => ['stat_cards'],
    ], isFreeTrial: false);

    planRestructureMigration()->up();

    expect($lookalike->fresh()->features['analytics_metrics'])->toBe(['stat_cards'])
        ->and($lookalike->fresh()->features['automation_enabled'])->toBeFalse();
});
