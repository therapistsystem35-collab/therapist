<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customTermsCreatePayload(int $planId, array $overrides = []): array
{
    return array_merge([
        'email' => 'custom-terms@example.test',
        'first_name' => 'Nadia',
        'middle_name' => '',
        'last_name' => 'Khoury',
        'phone' => '+96170004444',
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'license_nb' => 'LIC-CUSTOM',
        'clinic_address' => 'Beirut clinic',
        'plan_id' => $planId,
        'duration_months' => 'c:5',
        'custom_discount_percent' => '25',
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ], $overrides);
}

it('creates a therapist with custom duration and a one-off discount', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter Plan',
        'price' => 100.0,
        'max_patients' => 60,
        'max_storage_mb' => 2048,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::extendFromCurrent(
        null,
        SubscriptionDurationCalculator::daysFromMonths(5),
    );

    $this->actingAs($admin);

    $component = Livewire::test(AdminTherapistCreateModal::class);

    expect($component->get('plansPayload')[(string) $plan->id]['allows_custom'] ?? null)->toBeTrue();

    $component->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id));

    $profile = TherapistProfile::query()->latest('id')->first();
    $subscription = Subscription::query()->latest('id')->first();
    $payment = Payment::query()->where('subscription_id', $subscription?->id)->first();

    expect($profile)->not->toBeNull()
        ->and($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBe(5)
        ->and($subscription->discount_id)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(375.0)
        ->and(data_get($subscription->discount_json, 'source'))->toBe('admin_custom')
        ->and((float) data_get($subscription->discount_json, 'discount_value'))->toBe(25.0)
        ->and(data_get($subscription->plan_json, 'billing_mode'))->toBe('custom_admin')
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->max_patients)->toBe(60)
        ->and($payment)->not->toBeNull()
        ->and((float) $payment->amount)->toBe(375.0);

    // A per-therapist deal must never become a catalog discount.
    expect(DiscountSubscriptionPlan::query()->count())->toBe(0);
});

it('stores no discount snapshot when the custom percent is zero', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 80.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
            'duration_months' => 'c:3',
            'custom_discount_percent' => '0',
        ]));

    $subscription = Subscription::query()->latest('id')->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBe(3)
        ->and($subscription->discount_json)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(240.0);
});

it('rejects custom terms on a free trial plan at create time', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $this->actingAs($admin);

    $component = Livewire::test(AdminTherapistCreateModal::class);

    expect($component->get('plansPayload')[(string) $plan->id]['allows_custom'] ?? null)->toBeFalse();

    $component->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
        'duration_months' => 'c:6',
    ]));

    expect(Subscription::query()->count())->toBe(0)
        ->and(TherapistProfile::query()->count())->toBe(0);
});

it('rejects out-of-range custom duration and percent at create time', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 100.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin);

    $component = Livewire::test(AdminTherapistCreateModal::class);

    $component->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
        'duration_months' => 'c:13',
    ]));

    $component->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
        'duration_months' => 'c:5',
        'custom_discount_percent' => '101',
    ]));

    expect(Subscription::query()->count())->toBe(0)
        ->and(TherapistProfile::query()->count())->toBe(0);
});

it('ignores the catalog discount toggle when custom terms are used', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 100.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    $discount = DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'has_1_month' => true,
        'has_12_month' => true,
        'is_active' => true,
        'expiry_date' => null,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 10,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
            'duration_months' => 'c:4',
            'custom_discount_percent' => '30',
            'include_discount' => '1',
            'discount_id' => (string) $discount->id,
        ]));

    $subscription = Subscription::query()->latest('id')->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->discount_id)->toBeNull()
        ->and(data_get($subscription->discount_json, 'source'))->toBe('admin_custom')
        ->and((float) $subscription->total_price)->toBe(280.0);
});

it('rejects a catalog discount that does not cover the selected period', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 100.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    // Discount covers 12 months only, but the admin selected 1 month.
    $discount = DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'has_1_month' => false,
        'has_12_month' => true,
        'is_active' => true,
        'expiry_date' => null,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 10,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', customTermsCreatePayload((int) $plan->id, [
            'duration_months' => '1',
            'custom_discount_percent' => '',
            'include_discount' => '1',
            'discount_id' => (string) $discount->id,
        ]));

    expect(Subscription::query()->count())->toBe(0)
        ->and(TherapistProfile::query()->count())->toBe(0);
});
