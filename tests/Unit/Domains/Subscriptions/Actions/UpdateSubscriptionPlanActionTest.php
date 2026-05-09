<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

afterEach(fn () => Mockery::close());

function makeUpdateSubscriptionPlanDTO(): UpdateSubscriptionPlanDTO
{
    return new UpdateSubscriptionPlanDTO(
        name: 'Enterprise',
        price: 199.0,
        currency: 'USD',
        billingCycle: BillingCycle::Yearly,
        maxPatients: 1000,
        maxDocuments: 5000,
        maxTemplates: 100,
        maxStorageMb: 4096,
        maxWorkoutSessionsPerMonth: 5000,
        desc: null,
        isActive: false,
        sortOrder: 99,
    );
}

it('delegates id + DTO to the service and returns the updated plan', function () {
    $dto = makeUpdateSubscriptionPlanDTO();
    $expected = new SubscriptionPlan(['name' => 'Enterprise']);

    $service = Mockery::mock(ISubscriptionPlanService::class);
    $service
        ->shouldReceive('updatePlan')
        ->once()
        ->with(7, $dto)
        ->andReturn($expected);

    $action = new UpdateSubscriptionPlanAction($service);

    expect($action->execute(7, $dto))->toBe($expected);
});

it('propagates service exceptions to the caller', function () {
    $dto = makeUpdateSubscriptionPlanDTO();

    $service = Mockery::mock(ISubscriptionPlanService::class);
    $service
        ->shouldReceive('updatePlan')
        ->once()
        ->andThrow(new RuntimeException('not found'));

    (new UpdateSubscriptionPlanAction($service))->execute(123, $dto);
})->throws(RuntimeException::class, 'not found');
