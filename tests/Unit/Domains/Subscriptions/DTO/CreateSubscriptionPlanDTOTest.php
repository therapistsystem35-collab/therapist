<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;

function createPlanPayload(array $overrides = []): array
{
    return array_merge([
        'name' => ' Pro ',
        'price' => '49',
        'max_patients' => '100',
        'max_storage_mb' => '1024',
        'desc' => 'Pro tier',
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
    ], $overrides);
}

it('builds a DTO from an array, normalising name', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload());

    expect($dto)
        ->name->toBe('Pro')
        ->price->toBe(49.0)
        ->maxPatients->toBe(100)
        ->maxStorageMb->toBe(1024)
        ->desc->toBe('Pro tier')
        ->isActive->toBeTrue()
        ->has1Month->toBeTrue()
        ->has3Month->toBeFalse()
        ->has6Month->toBeFalse()
        ->has12Month->toBeFalse();
});

it('round-trips desc=null when missing or empty', function () {
    $payload = createPlanPayload(['desc' => '']);
    expect(CreateSubscriptionPlanDTO::fromArray($payload)->desc)->toBeNull();

    unset($payload['desc']);
    expect(CreateSubscriptionPlanDTO::fromArray($payload)->desc)->toBeNull();
});

it('produces a persistable flat array', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload());

    expect($dto->toArray())->toEqual([
        'name' => 'Pro',
        'price' => 49.0,
        'max_patients' => 100,
        'max_storage_mb' => 1024,
        'desc' => 'Pro tier',
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);
});
