<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;

afterEach(fn () => Mockery::close());

function makeCreateSubscriptionPlanDTO(): CreateSubscriptionPlanDTO
{
    return new CreateSubscriptionPlanDTO(
        name: 'Pro',
        price: 49.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 100,
        maxDocuments: 500,
        maxTemplates: 20,
        maxStorageMb: 2048,
        maxWorkoutSessionsPerMonth: 1000,
        desc: 'Pro tier',
        isActive: true,
        sortOrder: 1,
    );
}

it('delegates the DTO to the service and returns the created plan', function () {
    $dto = makeCreateSubscriptionPlanDTO();
    $expected = new SubscriptionPlan(['name' => 'Pro']);

    $service = Mockery::mock(ISubscriptionPlanService::class);
    $service
        ->shouldReceive('createPlan')
        ->once()
        ->with($dto)
        ->andReturn($expected);

    $action = new CreateSubscriptionPlanAction($service);

    expect($action->execute($dto))->toBe($expected);
});

it('propagates exceptions raised by the service', function () {
    $dto = makeCreateSubscriptionPlanDTO();

    $service = Mockery::mock(ISubscriptionPlanService::class);
    $service
        ->shouldReceive('createPlan')
        ->once()
        ->with($dto)
        ->andThrow(new RuntimeException('boom'));

    (new CreateSubscriptionPlanAction($service))->execute($dto);
})->throws(RuntimeException::class, 'boom');
