<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionSnapshots;
use Illuminate\Support\Carbon;

function snapshotPlan(): SubscriptionPlan
{
    return (new SubscriptionPlan)->forceFill([
        'id' => 7,
        'name' => 'Pro',
        'price' => '25.50',
        'max_patients' => '200',
        'max_storage_mb' => '5120',
        'has_1_month' => 1,
        'has_12_month' => 0,
        'duration_days' => '30',
        'is_free_trial' => 0,
    ]);
}

it('snapshots the plan for admin provisioning', function (): void {
    expect(SubscriptionSnapshots::plan(snapshotPlan()))->toBe([
        'id' => 7,
        'name' => 'Pro',
        'price' => 25.5,
        'max_patients' => 200,
        'max_storage_mb' => 5120,
        'has_1_month' => true,
        'has_12_month' => false,
        'duration_days' => 30,
        'is_free_trial' => false,
    ]);
});

it('snapshots the plan for checkout without the admin-only keys', function (): void {
    expect(SubscriptionSnapshots::checkoutPlan(snapshotPlan()))->toBe([
        'id' => 7,
        'name' => 'Pro',
        'price' => 25.5,
        'max_patients' => 200,
        'max_storage_mb' => 5120,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);
});

it('snapshots the discount', function (): void {
    $discount = (new DiscountSubscriptionPlan)->forceFill([
        'id' => 3,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => '15',
        'is_active' => 1,
        'expiry_date' => Carbon::parse('2027-02-01'),
        'has_1_month' => 0,
        'has_12_month' => 1,
    ]);

    expect(SubscriptionSnapshots::discount($discount))->toBe([
        'id' => 3,
        'discount_type' => DiscountType::Percentage->value,
        'discount_value' => 15.0,
        'is_active' => true,
        'expiry_date' => '2027-02-01',
        'has_1_month' => false,
        'has_12_month' => true,
    ]);
});
