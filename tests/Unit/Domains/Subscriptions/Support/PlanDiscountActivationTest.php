<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Support\PlanDiscountActivation;
use Illuminate\Support\Carbon;

it('blocks a new discount when the plan already has an active one', function (): void {
    $discounts = Mockery::mock(DiscountSubscriptionPlanRepository::class);
    $discounts->shouldReceive('hasActiveDiscount')->once()->with(4)->andReturn(true);

    expect((new PlanDiscountActivation($discounts))->creationBlock(4))->toBe(PlanDiscountActivation::ALREADY_ACTIVE);
});

it('allows a new discount when the plan has none active', function (): void {
    $discounts = Mockery::mock(DiscountSubscriptionPlanRepository::class);
    $discounts->shouldReceive('hasActiveDiscount')->once()->with(4)->andReturn(false);

    expect((new PlanDiscountActivation($discounts))->creationBlock(4))->toBeNull();
});

it('blocks activation when another discount is active or this one has expired', function (): void {
    Carbon::setTestNow('2026-11-01');
    $active = new DiscountSubscriptionPlan;
    $active->id = 9;
    $active->expiry_date = '2026-12-01';

    $discounts = Mockery::mock(DiscountSubscriptionPlanRepository::class);
    $discounts->shouldReceive('hasActiveDiscount')->once()->with(4, 9)->andReturn(true);

    expect((new PlanDiscountActivation($discounts))->activationBlock(4, $active))->toBe(PlanDiscountActivation::ANOTHER_ACTIVE);

    $expired = new DiscountSubscriptionPlan;
    $expired->id = 10;
    $expired->expiry_date = '2026-10-01';
    $open = Mockery::mock(DiscountSubscriptionPlanRepository::class);
    $open->shouldReceive('hasActiveDiscount')->once()->with(4, 10)->andReturn(false);

    expect((new PlanDiscountActivation($open))->activationBlock(4, $expired))->toBe(PlanDiscountActivation::EXPIRED)
        ->and(PlanDiscountActivation::isExpired($expired))->toBeTrue()
        ->and(PlanDiscountActivation::isExpired($active))->toBeFalse();

    Carbon::setTestNow();
});
