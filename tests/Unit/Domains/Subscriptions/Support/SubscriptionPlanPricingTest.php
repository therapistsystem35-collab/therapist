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

it('computes a custom percentage total and rounds to two decimals', function () {
    expect(SubscriptionPlanPricing::computeTotalFromPercent(99.0, 7, 17.0))->toBe(575.19)
        ->and(SubscriptionPlanPricing::computeTotalFromPercent(50.0, 5, 0.0))->toBe(250.0)
        ->and(SubscriptionPlanPricing::computeTotalFromPercent(50.0, 5, 100.0))->toBe(0.0);
});

it('validates custom duration and discount ranges', function () {
    expect(SubscriptionPlanPricing::isValidCustomMonths(1))->toBeTrue()
        ->and(SubscriptionPlanPricing::isValidCustomMonths(12))->toBeTrue()
        ->and(SubscriptionPlanPricing::isValidCustomMonths(0))->toBeFalse()
        ->and(SubscriptionPlanPricing::isValidCustomMonths(13))->toBeFalse()
        ->and(SubscriptionPlanPricing::isValidCustomPercent(0.0))->toBeTrue()
        ->and(SubscriptionPlanPricing::isValidCustomPercent(100.0))->toBeTrue()
        ->and(SubscriptionPlanPricing::isValidCustomPercent(-1.0))->toBeFalse()
        ->and(SubscriptionPlanPricing::isValidCustomPercent(100.5))->toBeFalse();
});

it('allows custom terms only on paid plans that offer month billing', function () {
    $monthly = new SubscriptionPlan([
        'has_1_month' => true,
        'has_12_month' => false,
        'is_free_trial' => false,
    ]);

    $dayOnly = new SubscriptionPlan([
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => false,
    ]);

    $trial = new SubscriptionPlan([
        'has_1_month' => true,
        'has_12_month' => true,
        'is_free_trial' => true,
    ]);

    expect(SubscriptionPlanPricing::supportsCustomTerms($monthly))->toBeTrue()
        ->and(SubscriptionPlanPricing::supportsCustomTerms($dayOnly))->toBeFalse()
        ->and(SubscriptionPlanPricing::supportsCustomTerms($trial))->toBeFalse();
});

it('builds a custom discount snapshot that reads as a percentage', function () {
    $snapshot = SubscriptionPlanPricing::customDiscountSnapshot(25.0);

    expect($snapshot['source'])->toBe('admin_custom')
        ->and($snapshot['discount_type'])->toBe(DiscountType::Percentage->value)
        ->and($snapshot['discount_value'])->toBe(25.0)
        ->and($snapshot['expiry_date'])->toBeNull();
});

it('applies a discount only when it is valid today and covers the period', function () {
    Carbon::setTestNow('2026-12-31 10:00:00');

    $discount = fn (array $attributes): DiscountSubscriptionPlan => new DiscountSubscriptionPlan([
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => true,
        ...$attributes,
    ]);

    $valid = $discount([]);

    expect(SubscriptionPlanPricing::applicableDiscount($valid, 12))->toBe($valid)
        ->and(SubscriptionPlanPricing::applicableDiscount(null, 12))->toBeNull()
        ->and(SubscriptionPlanPricing::applicableDiscount($valid, 1))->toBeNull()
        ->and(SubscriptionPlanPricing::applicableDiscount($discount(['is_active' => false]), 12))->toBeNull()
        ->and(SubscriptionPlanPricing::applicableDiscount($discount(['expiry_date' => '2026-12-30']), 12))->toBeNull()
        ->and(SubscriptionPlanPricing::applicableDiscount($discount(['expiry_date' => '2026-12-31']), 12))->not->toBeNull();

    Carbon::setTestNow();
});
