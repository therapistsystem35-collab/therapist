<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;

/*
 * Guardrails for the plan feature system. The catalogue is what an admin can
 * grant; the gate is what the code checks. If they drift, a key is either
 * grantable and never checked (an orphan) or checked and never grantable.
 */

it('keeps the catalogue and the metric gate in exact agreement, both directions', function (): void {
    $catalogue = SubscriptionPlanFeatureCatalog::analyticsMetricKeys();
    $gate = array_values((new ReflectionClass(PhysioAnalyticsMetricGate::class))->getConstants());

    expect(array_values(array_diff($gate, $catalogue)))->toBe(
        [],
        'Checked by PhysioAnalyticsMetricGate but not grantable in the catalogue',
    )->and(array_values(array_diff($catalogue, $gate)))->toBe(
        [],
        'Grantable in the catalogue but never checked by PhysioAnalyticsMetricGate',
    )->and(count($catalogue))->toBe(count(array_unique($catalogue)));
});

it('ships every metric dependency pair together on every seeded plan', function (string $planName, array $features): void {
    foreach (SubscriptionPlanFeatureCatalog::METRIC_DEPENDENCY_PAIRS as [$first, $second]) {
        $hasFirst = in_array($first, $features['analytics_metrics'], true);
        $hasSecond = in_array($second, $features['analytics_metrics'], true);

        expect($hasFirst)->toBe(
            $hasSecond,
            "{$planName} grants exactly one of [{$first}, {$second}]; the key insight needs both.",
        );
    }
})->with(fn (): array => array_map(
    static fn (string $name, array $features): array => [$name, $features],
    array_keys(SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName()),
    SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName(),
));

it('never seeds the reminders metric on a plan without automation', function (string $planName, array $features): void {
    $showsReminders = in_array('reminders_sent', $features['analytics_metrics'], true);

    expect(! $showsReminders || $features['automation_enabled'])
        ->toBeTrue("{$planName} shows reminders but sends none");
})->with(fn (): array => array_map(
    static fn (string $name, array $features): array => [$name, $features],
    array_keys(SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName()),
    SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName(),
));

it('matches the target tier matrix', function (): void {
    $trial = SubscriptionPlanFeatureCatalog::freeTrialFeatures();
    $starter = SubscriptionPlanFeatureCatalog::starterFeatures();
    $basic = SubscriptionPlanFeatureCatalog::basicFeatures();
    $all = SubscriptionPlanFeatureCatalog::analyticsMetricKeys();

    expect($trial['analytics_metrics'])->toEqualCanonicalizing(array_values(array_diff($all, ['reminders_sent'])))
        ->and($trial['automation_enabled'])->toBeFalse()
        ->and($trial['online_booking_enabled'])->toBeFalse()
        ->and($trial['analytics_exports_enabled'])->toBeFalse()
        ->and($trial['document_exports_enabled'])->toBeFalse()
        ->and($starter['analytics_metrics'])->toEqualCanonicalizing([
            'stat_cards', 'case_completion_rate', 'unbooked_patients_list', 'session_busiest_days',
        ])
        ->and($starter['automation_enabled'])->toBeFalse()
        ->and($starter['analytics_exports_enabled'])->toBeFalse()
        ->and($starter['document_exports_enabled'])->toBeTrue()
        ->and($basic['analytics_metrics'])->toEqualCanonicalizing($all)
        ->and($basic['automation_enabled'])->toBeTrue()
        ->and($basic['analytics_exports_enabled'])->toBeTrue()
        ->and($basic['document_exports_enabled'])->toBeTrue()
        // Free Trial and Starter used to be byte-identical.
        ->and($trial)->not->toEqual($starter);
});

it('warns about reminders without automation and a half key-insight pair, and nothing else', function (): void {
    expect(SubscriptionPlanFeatureCatalog::coherenceWarnings(SubscriptionPlanFeatureCatalog::basicFeatures()))->toBe([])
        ->and(SubscriptionPlanFeatureCatalog::coherenceWarnings(SubscriptionPlanFeatureCatalog::starterFeatures()))->toBe([]);

    $remindersOnly = SubscriptionPlanFeatureCatalog::coherenceWarnings([
        'automation_enabled' => false,
        'analytics_metrics' => ['reminders_sent'],
    ]);
    expect($remindersOnly)->toHaveCount(1)
        ->and($remindersOnly[0])->toContain('automation is off');

    $halfPair = SubscriptionPlanFeatureCatalog::coherenceWarnings([
        'automation_enabled' => true,
        'analytics_metrics' => ['session_busiest_days'],
    ]);
    expect($halfPair)->toHaveCount(1)
        ->and($halfPair[0])->toContain('key insight');
});

it('treats a plan without the document exports key as granted', function (): void {
    $legacy = SubscriptionPlanFeatureCatalog::normalizeForForm([
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => [],
    ]);

    expect($legacy['document_exports_enabled'])->toBeTrue();
});
