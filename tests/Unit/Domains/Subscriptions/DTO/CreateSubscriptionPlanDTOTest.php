<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;

function createPlanPayload(array $overrides = []): array
{
    return array_merge([
        'name' => '  Pro  ',
        'price' => '49.50',
        'currency' => 'usd',
        'billing_cycle' => 'monthly',
        'max_patients' => '120',
        'max_documents' => '500',
        'max_templates' => '15',
        'max_storage_mb' => '2048',
        'max_workout_sessions_per_month' => '999',
        'desc' => 'Pro tier',
        'is_active' => true,
        'sort_order' => '5',
    ], $overrides);
}

it('builds a DTO from an array, normalising name + currency', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload());

    expect($dto)
        ->name->toBe('Pro')
        ->price->toBe(49.5)
        ->currency->toBe('USD')
        ->billingCycle->toBe(BillingCycle::Monthly)
        ->maxPatients->toBe(120)
        ->maxDocuments->toBe(500)
        ->maxTemplates->toBe(15)
        ->maxStorageMb->toBe(2048)
        ->maxWorkoutSessionsPerMonth->toBe(999)
        ->desc->toBe('Pro tier')
        ->isActive->toBeTrue()
        ->sortOrder->toBe(5);
});

it('falls back to USD when currency is missing', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload(['currency' => null]));

    expect($dto->currency)->toBe('USD');
});

it('treats an empty desc as null', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload(['desc' => '']));

    expect($dto->desc)->toBeNull();
});

it('treats a missing desc as null', function () {
    $payload = createPlanPayload();
    unset($payload['desc']);

    $dto = CreateSubscriptionPlanDTO::fromArray($payload);

    expect($dto->desc)->toBeNull();
});

it('defaults is_active to true when the key is missing', function () {
    $payload = createPlanPayload();
    unset($payload['is_active']);

    $dto = CreateSubscriptionPlanDTO::fromArray($payload);

    expect($dto->isActive)->toBeTrue();
});

it('respects an explicit is_active=false', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload(['is_active' => false]));

    expect($dto->isActive)->toBeFalse();
});

it('returns a flat array ready for persistence', function () {
    $dto = CreateSubscriptionPlanDTO::fromArray(createPlanPayload());

    expect($dto->toArray())->toEqual([
        'name' => 'Pro',
        'price' => 49.5,
        'currency' => 'USD',
        'billing_cycle' => 'monthly',
        'max_patients' => 120,
        'max_documents' => 500,
        'max_templates' => 15,
        'max_storage_mb' => 2048,
        'max_workout_sessions_per_month' => 999,
        'desc' => 'Pro tier',
        'is_active' => true,
        'sort_order' => 5,
    ]);
});

it('rejects an unknown billing cycle', function () {
    CreateSubscriptionPlanDTO::fromArray(createPlanPayload(['billing_cycle' => 'biennial']));
})->throws(ValueError::class);
