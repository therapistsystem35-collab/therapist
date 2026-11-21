<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\FeatureUpgradeHints;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;

function featureUpgradeHintPlan(string $name, float $price, array $features, array $attributes = []): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create([
        'name' => $name,
        'price' => $price,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => $features,
        ...$attributes,
    ]);
}

it('names the cheapest active purchasable plan that grants reminders', function (): void {
    featureUpgradeHintPlan('Starter', 10, SubscriptionPlanFeatureCatalog::starterFeatures());
    featureUpgradeHintPlan('Pro', 60, SubscriptionPlanFeatureCatalog::basicFeatures());
    featureUpgradeHintPlan('Basic', 30, SubscriptionPlanFeatureCatalog::basicFeatures());

    expect(app(FeatureUpgradeHints::class)->planGrantingReminders())->toBe('Basic');
});

it('never names a free trial, an inactive plan or one without reminders', function (): void {
    featureUpgradeHintPlan('Starter', 10, SubscriptionPlanFeatureCatalog::starterFeatures());
    featureUpgradeHintPlan('Free Trial', 0, SubscriptionPlanFeatureCatalog::freeTrialFeatures(), ['is_free_trial' => true]);
    featureUpgradeHintPlan('Retired', 20, SubscriptionPlanFeatureCatalog::basicFeatures(), ['is_active' => false]);

    expect(app(FeatureUpgradeHints::class)->planGrantingReminders())->toBeNull();
});

it('is null with an empty catalogue', function (): void {
    expect(app(FeatureUpgradeHints::class)->planGrantingReminders())->toBeNull();
});
