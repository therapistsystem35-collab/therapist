<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

it('persists a subscription plan through the action', function () {
    $dto = new CreateSubscriptionPlanDTO(
        name: 'Pro',
        price: 49.0,
        maxPatients: 250,
        maxStorageMb: 4096,
        desc: 'Pro tier',
        isActive: true,
        has1Month: true,
        has3Month: false,
        has6Month: false,
        has12Month: false,
    );

    $plan = app(CreateSubscriptionPlanAction::class)->execute($dto);

    expect($plan)
        ->toBeInstanceOf(SubscriptionPlan::class)
        ->name->toBe('Pro')
        ->price->toBe(49.0)
        ->max_storage_mb->toBe(4096)
        ->is_active->toBeTrue();
});
