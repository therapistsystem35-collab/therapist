<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Illuminate\Support\Carbon;

it('computes percentage discount on period total', function () {
    $discount = new DiscountSubscriptionPlan([
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
    ]);

    expect(SubscriptionPlanPricing::computeTotal(50.0, 12, $discount))->toBe(540.0);
});

it('computes fixed discount on period total', function () {
    $discount = new DiscountSubscriptionPlan([
        'discount_type' => DiscountType::Fixed,
        'discount_value' => 25,
        'is_active' => true,
    ]);

    expect(SubscriptionPlanPricing::computeTotal(40.0, 12, $discount))->toBe(455.0);
});

it('never returns a negative total', function () {
    $discount = new DiscountSubscriptionPlan([
        'discount_type' => DiscountType::Fixed,
        'discount_value' => 500,
        'is_active' => true,
    ]);

    expect(SubscriptionPlanPricing::computeTotal(10.0, 1, $discount))->toBe(0.0);
});

it('rounds annual totals to the nearest monthly equivalent whole currency unit', function () {
    expect(SubscriptionPlanPricing::monthlyEquivalent(153.0, 12))->toBe(13.0)
        ->and(SubscriptionPlanPricing::monthlyEquivalent(500.0, 12))->toBe(42.0)
        ->and(SubscriptionPlanPricing::monthlyEquivalent(12.75, 1))->toBe(12.75);
});

it('detects whether a plan supports a billing period', function () {
    $plan = new SubscriptionPlan([
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    expect(SubscriptionPlanPricing::planSupportsPeriod($plan, 1))->toBeTrue()
        ->and(SubscriptionPlanPricing::planSupportsPeriod($plan, 12))->toBeTrue()
        ->and(SubscriptionPlanPricing::planSupportsPeriod($plan, 3))->toBeFalse()
        ->and(SubscriptionPlanPricing::planSupportsPeriod($plan, 6))->toBeFalse();
});

it('detects active non-expired discounts', function () {
    $active = new DiscountSubscriptionPlan([
        'is_active' => true,
        'expiry_date' => Carbon::tomorrow(),
    ]);

    $expired = new DiscountSubscriptionPlan([
        'is_active' => true,
        'expiry_date' => Carbon::yesterday(),
    ]);

    $inactive = new DiscountSubscriptionPlan([
        'is_active' => false,
        'expiry_date' => Carbon::tomorrow(),
    ]);

    expect(SubscriptionPlanPricing::isDiscountCurrentlyValid($active))->toBeTrue()
        ->and(SubscriptionPlanPricing::isDiscountCurrentlyValid($expired))->toBeFalse()
        ->and(SubscriptionPlanPricing::isDiscountCurrentlyValid($inactive))->toBeFalse();
});

it('checks discount billing period flags', function () {
    $discount = new DiscountSubscriptionPlan([
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    expect(SubscriptionPlanPricing::discountAppliesToPeriod($discount, 12))->toBeTrue()
        ->and(SubscriptionPlanPricing::discountAppliesToPeriod($discount, 1))->toBeFalse()
        ->and(SubscriptionPlanPricing::discountAppliesToPeriod($discount, 3))->toBeFalse();
});

it('lists only supported billing period months', function () {
    expect(SubscriptionPlanPricing::billingPeriodMonths())->toBe([1, 12]);
});
