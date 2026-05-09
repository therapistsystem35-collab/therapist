<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;

function updatePlanPayload(array $overrides = []): array
{
    return array_merge([
        'name' => ' Enterprise ',
        'price' => '199',
        'currency' => 'eur',
        'billing_cycle' => 'yearly',
        'max_patients' => '1000',
        'max_documents' => '5000',
        'max_templates' => '100',
        'max_storage_mb' => '4096',
        'max_workout_sessions_per_month' => '5000',
        'desc' => 'Top tier',
        'is_active' => false,
        'sort_order' => '99',
    ], $overrides);
}

it('builds an update DTO from an array', function () {
    $dto = UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload());

    expect($dto)
        ->name->toBe('Enterprise')
        ->price->toBe(199.0)
        ->currency->toBe('EUR')
        ->billingCycle->toBe(BillingCycle::Yearly)
        ->maxPatients->toBe(1000)
        ->maxDocuments->toBe(5000)
        ->maxTemplates->toBe(100)
        ->maxStorageMb->toBe(4096)
        ->maxWorkoutSessionsPerMonth->toBe(5000)
        ->desc->toBe('Top tier')
        ->isActive->toBeFalse()
        ->sortOrder->toBe(99);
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
        'currency' => 'EUR',
        'billing_cycle' => 'yearly',
        'max_patients' => 1000,
        'max_documents' => 5000,
        'max_templates' => 100,
        'max_storage_mb' => 4096,
        'max_workout_sessions_per_month' => 5000,
        'desc' => 'Top tier',
        'is_active' => false,
        'sort_order' => 99,
    ]);
});

it('rejects an unknown billing cycle', function () {
    UpdateSubscriptionPlanDTO::fromArray(updatePlanPayload(['billing_cycle' => 'weekly']));
})->throws(ValueError::class);
