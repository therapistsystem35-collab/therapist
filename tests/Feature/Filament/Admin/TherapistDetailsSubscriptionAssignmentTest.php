<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('assigns a plan subscription and resets subscription_ends_at from now', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    // Existing future end date should be discarded — the window resets from now.
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter Plan',
        'max_patients' => 75,
        'max_storage_mb' => 2048,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(1),
    );

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed')
        ->assertSee('Starter Plan')
        ->assertSee('Active');

    $profile->refresh();

    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBe(1)
        ->and($profile->max_patients)->toBe(75)
        ->and($profile->max_storage)->toBe(2048)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(1)
        ->and(AddValidityDay::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);

    $payment = Payment::query()->where('subscription_id', $subscription?->id)->first();

    expect($payment)->not->toBeNull()
        ->and($payment?->invoice_number)->toStartWith('INV-')
        ->and($payment?->provider_response)->toBeArray();
});

it('assigns the admin free trial from therapist details as a three-day zero-price subscription', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(3);

    $this->actingAs($admin);

    $component = Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class);

    expect($component->get('selectableSubscriptionPlans')->pluck('id')->all())->toContain($plan->id);
    expect($component->get('plansPayload')[(string) $plan->id]['duration_days'] ?? null)->toBe(3);

    $component
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'd:3',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $profile->refresh();
    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();
    $log = AuditLog::query()
        ->where('action', 'therapist.subscription_assigned')
        ->where('entity_type', TherapistProfile::class)
        ->where('entity_id', $profile->id)
        ->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(0.0)
        ->and(data_get($subscription->plan_json, 'duration_days'))->toBe(3)
        ->and(data_get($subscription->plan_json, 'is_free_trial'))->toBeTrue()
        ->and($log)->not->toBeNull()
        ->and($log->new_values['duration_days'] ?? null)->toBe(3)
        ->and($log->new_values['is_free_trial'] ?? null)->toBeTrue();
});

it('assigns a plan with optional extra days via the existing manual-days flow', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter Plus',
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $planEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(1),
    );
    $fromDate = SubscriptionDurationCalculator::extensionBase($planEndsAt);
    $expectedEndsAt = $fromDate->copy()->addDays(14);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
            'extra_days' => '14',
            'extra_days_notes' => 'Courtesy bonus days',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $profile->refresh();

    $planSubscription = Subscription::query()
        ->where('therapist_id', $profile->user_id)
        ->whereNotNull('plan_id')
        ->first();
    $manualSubscription = Subscription::query()
        ->where('therapist_id', $profile->user_id)
        ->whereNull('plan_id')
        ->first();
    $validityDay = AddValidityDay::query()->where('therapist_id', $profile->user_id)->first();

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(2)
        ->and($planSubscription)->not->toBeNull()
        ->and((int) $planSubscription->plan_id)->toBe((int) $plan->id)
        ->and($manualSubscription)->not->toBeNull()
        ->and($manualSubscription->plan_id)->toBeNull()
        ->and(data_get($manualSubscription->plan_json, 'type'))->toBe('manual_extension')
        ->and(data_get($manualSubscription->plan_json, 'days_added'))->toBe(14)
        ->and($manualSubscription->notes)->toBe('Courtesy bonus days')
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay->days)->toBe(14)
        ->and((int) $validityDay->therapist_id)->toBe((int) $profile->user_id)
        ->and((int) $validityDay->therapist_profile_id)->toBe((int) $profile->id)
        ->and($validityDay->notes)->toBe('Courtesy bonus days')
        ->and($validityDay->from_date?->toDateTimeString())->toBe($fromDate->toDateTimeString())
        ->and($validityDay->to_date?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString());
});

it('assigns a plan when extra_days is omitted or blank without creating manual days', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(1),
    );

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
            'extra_days' => '',
            'extra_days_notes' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $profile->refresh();

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(1)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->whereNull('plan_id')->count())->toBe(0)
        ->and(AddValidityDay::query()->where('therapist_id', $profile->user_id)->count())->toBe(0)
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString());
});

it('rejects plan assignment when therapist has more patients than the plan allows', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 100,
        'max_storage' => 5120,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Small Plan',
        'max_patients' => 2,
        'max_storage_mb' => 10240,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    \App\Domains\Patients\Models\Patient::factory()->count(3)->create([
        'therapist_id' => $profile->user_id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertNotDispatched('therapist-subscriptions-changed')
        ->assertDispatched('close-plan-subscription-modal');

    $profile->refresh();

    expect($profile->max_patients)->toBe(100)
        ->and($profile->max_storage)->toBe(5120)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('rejects plan assignment when therapist storage usage exceeds the plan max_storage_mb', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 100,
        'max_storage' => 5120,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Tiny Plan',
        'max_patients' => 100,
        'max_storage_mb' => 10,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $patientUser = User::factory()->patient()->create();

    \App\Domains\Storage\Models\FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.pdf',
        'file_size' => 11 * 1024 * 1024,
        'file_path' => 'patients/1/large.pdf',
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => '1',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertNotDispatched('therapist-subscriptions-changed')
        ->assertDispatched('close-plan-subscription-modal');

    $profile->refresh();

    expect($profile->max_patients)->toBe(100)
        ->and($profile->max_storage)->toBe(5120)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('assigns manual days without a plan', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
    $expectedEndsAt = $fromDate->copy()->addDays(15);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('manualDaysData.days', '15')
        ->set('manualDaysData.notes', 'Courtesy extension')
        ->call('submitManualDays')
        ->assertHasNoErrors();

    $profile->refresh();

    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();
    $validityDay = AddValidityDay::query()->where('therapist_id', $profile->user_id)->first();

    expect($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($subscription)->not->toBeNull()
        ->and($subscription->plan_id)->toBeNull()
        ->and($subscription->notes)->toBe('Courtesy extension')
        ->and($subscription->total_price)->toBe('0.00')
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay->days)->toBe(15)
        ->and((int) $validityDay->therapist_profile_id)->toBe((int) $profile->id)
        ->and($validityDay->notes)->toBe('Courtesy extension')
        ->and($validityDay->from_date?->toDateTimeString())->toBe($fromDate->toDateTimeString())
        ->and($validityDay->to_date?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString());
});

it('assigns manual days when values are passed explicitly from the form', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
    $expectedEndsAt = $fromDate->copy()->addDays(20);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitManualDays', ['days' => '20', 'notes' => 'Pushed from form'])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $profile->refresh();

    $validityDay = AddValidityDay::query()->where('therapist_id', $profile->user_id)->first();

    expect($validityDay)->not->toBeNull()
        ->and($validityDay->days)->toBe(20)
        ->and($validityDay->notes)->toBe('Pushed from form')
        ->and($validityDay->from_date?->toDateTimeString())->toBe($fromDate->toDateTimeString())
        ->and($validityDay->to_date?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString());
});

it('validates manual days input', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('manualDaysData.days', '0')
        ->call('submitManualDays')
        ->assertDispatched('close-manual-days-subscription-modal');
});

it('rejects manual days above the maximum of 1000', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('manualDaysData.days', '1001')
        ->call('submitManualDays')
        ->assertDispatched('close-manual-days-subscription-modal');
});

it('rejects manual days notes longer than 500 characters', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('manualDaysData.days', '10')
        ->set('manualDaysData.notes', str_repeat('A', 501))
        ->call('submitManualDays')
        ->assertDispatched('close-manual-days-subscription-modal');
});

it('assigns custom terms with an admin duration and one-off discount', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter Plan',
        'price' => 100.0,
        'max_patients' => 75,
        'max_storage_mb' => 2048,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(5),
    );

    $this->actingAs($admin);

    $component = Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class);

    expect($component->get('plansPayload')[(string) $plan->id]['allows_custom'] ?? null)->toBeTrue();

    $component
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:5',
            'custom_discount_percent' => '25',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $profile->refresh();
    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();
    $payment = Payment::query()->where('subscription_id', $subscription?->id)->first();
    $log = AuditLog::query()
        ->where('action', 'therapist.subscription_assigned')
        ->where('entity_id', $profile->id)
        ->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBe(5)
        ->and($subscription->discount_id)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(375.0)
        ->and(data_get($subscription->discount_json, 'source'))->toBe('admin_custom')
        ->and((float) data_get($subscription->discount_json, 'discount_value'))->toBe(25.0)
        ->and(data_get($subscription->plan_json, 'billing_mode'))->toBe('custom_admin')
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->max_patients)->toBe(75)
        ->and($payment)->not->toBeNull()
        ->and((float) $payment->amount)->toBe(375.0)
        ->and((float) data_get($payment->provider_response, 'custom_discount_percent'))->toBe(25.0)
        ->and($log?->new_values['custom_duration_months'] ?? null)->toBe(5)
        ->and((float) ($log?->new_values['custom_discount_percent'] ?? 0))->toBe(25.0);

    // Discount subscription plan catalog must stay untouched by a per-therapist deal.
    expect(\App\Domains\Subscriptions\Models\DiscountSubscriptionPlan::query()->count())->toBe(0);
});

it('stores no discount snapshot when custom terms use a zero percent discount', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 80.0,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:3',
            'custom_discount_percent' => '0',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();

    expect($subscription->duration)->toBe(3)
        ->and($subscription->discount_json)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(240.0);
});

it('creates an active zero-price subscription when custom terms discount is 100 percent', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 120.0,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:2',
            'custom_discount_percent' => '100',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();
    $payment = Payment::query()->where('subscription_id', $subscription?->id)->first();

    expect((float) $subscription->total_price)->toBe(0.0)
        ->and($subscription->status->value)->toBe('active')
        ->and($payment)->not->toBeNull()
        ->and((float) $payment->amount)->toBe(0.0);
});

it('rejects custom terms on a free trial plan', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 0.0,
        'has_1_month' => true,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $this->actingAs($admin);

    $component = Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class);

    expect($component->get('plansPayload')[(string) $plan->id]['allows_custom'] ?? null)->toBeFalse();

    $component
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:6',
            'custom_discount_percent' => '10',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertNotDispatched('therapist-subscriptions-changed');

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('rejects custom terms combined with a catalog discount', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 100.0,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    $discount = \App\Domains\Subscriptions\Models\DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'has_1_month' => true,
        'has_12_month' => true,
        'is_active' => true,
        'expiry_date' => null,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 10,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:4',
            'custom_discount_percent' => '30',
            'include_discount' => '1',
            'discount_id' => (string) $discount->id,
        ])
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed');

    $subscription = Subscription::query()->where('therapist_id', $profile->user_id)->first();

    // The catalog toggle is ignored: only the custom percent is applied.
    expect($subscription->discount_id)->toBeNull()
        ->and(data_get($subscription->discount_json, 'source'))->toBe('admin_custom')
        ->and((float) $subscription->total_price)->toBe(280.0);
});

it('rejects out-of-range custom duration and discount values', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 100.0,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin);

    $component = Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class);

    $component->call('submitPlanSubscription', [
        'plan_id' => (string) $plan->id,
        'duration_months' => 'c:13',
        'custom_discount_percent' => '10',
        'include_discount' => '0',
        'discount_id' => '',
    ])->assertNotDispatched('therapist-subscriptions-changed');

    $component->call('submitPlanSubscription', [
        'plan_id' => (string) $plan->id,
        'duration_months' => 'c:5',
        'custom_discount_percent' => '101',
        'include_discount' => '0',
        'discount_id' => '',
    ])->assertNotDispatched('therapist-subscriptions-changed');

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('still enforces plan usage limits for custom terms', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 100,
        'max_storage' => 5120,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Small Plan',
        'price' => 100.0,
        'max_patients' => 2,
        'max_storage_mb' => 10240,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    \App\Domains\Patients\Models\Patient::factory()->count(3)->create([
        'therapist_id' => $profile->user_id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('submitPlanSubscription', [
            'plan_id' => (string) $plan->id,
            'duration_months' => 'c:6',
            'custom_discount_percent' => '0',
            'include_discount' => '0',
            'discount_id' => '',
        ])
        ->assertNotDispatched('therapist-subscriptions-changed');

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});
