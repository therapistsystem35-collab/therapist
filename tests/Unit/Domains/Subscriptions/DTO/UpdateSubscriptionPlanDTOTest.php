<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;

function updatePlanPayload(array $overrides = []): array
{
    return array_merge([
        'name' => ' Enterprise ',
        'price' => '199',
        'max_patients' => '1000',
        'max_storage_mb' => '4096',
        'desc' => 'Top tier',
        'is_active' => false,
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => true,
        'has_12_month' => false,
    ], $overrides);
}

it('builds an update DTO from an array', function () {
    $dto = UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload());

    expect($dto)
        ->name->toBe('Enterprise')
        ->price->toBe(199.0)
        ->maxPatients->toBe(1000)
        ->maxStorageMb->toBe(4096)
        ->desc->toBe('Top tier')
        ->isActive->toBeFalse()
        ->has1Month->toBeFalse()
        ->has3Month->toBeTrue()
        ->has6Month->toBeTrue()
        ->has12Month->toBeFalse();
});

it('round-trips desc=null when missing or empty', function () {
    $payload = updatePlanPayload(['desc' => '']);
    expect(UpdateSubscriptionPlanDTO::fromArray($payload)->desc)->toBeNull();

    unset($payload['desc']);
    expect(UpdateSubscriptionPlanDTO::fromArray($payload)->desc)->toBeNull();
});

it('produces a persistable flat array', function () {
    $dto = UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload());

    expect($dto->toArray())->toEqual([
        'name' => 'Enterprise',
        'price' => 199.0,
        'max_patients' => 1000,
        'max_storage_mb' => 4096,
        'desc' => 'Top tier',
        'is_active' => false,
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => true,
        'has_12_month' => false,
        'duration_days' => null,
    ]);
});

it('omits features from toArray when not provided so updates do not wipe catalog flags', function () {
    $dto = UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload());

    expect($dto->features)->toBeNull()
        ->and($dto->featuresProvided)->toBeFalse()
        ->and($dto->toArray())->not->toHaveKey('features');
});

it('includes features in toArray when explicitly provided', function () {
    $features = SubscriptionPlanFeatureCatalog::basicFeatures();
    $dto = UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload(['features' => $features]));

    expect($dto->features)->toEqual($features)
        ->and($dto->featuresProvided)->toBeTrue()
        ->and($dto->toArray()['features'])->toEqual($features);
});
