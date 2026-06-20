<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

it('updates a subscription plan through the action', function () {
    $existing = SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 9.0,
    ]);

    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Starter Plus',
        price: 14.0,
        maxPatients: 50,
        maxStorageMb: 2048,
        desc: 'Was Starter',
        isActive: false,
        has1Month: true,
        has3Month: false,
        has6Month: true,
        has12Month: false,
    );

    $updated = app(UpdateSubscriptionPlanAction::class)->execute($existing->id, $dto);

    expect($updated->id)->toBe($existing->id)
        ->and($updated->name)->toBe('Starter Plus')
        ->and($updated->price)->toBe(14.0)
        ->and($updated->is_active)->toBeFalse()
        ->and($updated->has_1_month)->toBeTrue()
        ->and($updated->has_6_month)->toBeTrue();
});
