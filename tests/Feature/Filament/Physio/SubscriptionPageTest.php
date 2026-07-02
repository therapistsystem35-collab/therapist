<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription;
use Livewire\Livewire;

function physioSubscriptionTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

it('allows a physio therapist to view paid subscription plans', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Professional')
        ->assertSee('Billing period')
        ->assertSee('Subscribe')
        ->assertSee('Confirm subscription')
        ->assertSee('Payment processing will be enabled soon')
        ->assertDontSee('Free Tier');
});

it('shows current plan banner and cancel footer when subscription is active', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->addDays(25),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Enterprise',
        'price' => 99.0,
        'max_patients' => 200,
        'max_storage_mb' => 10240,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 99.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Your current plan')
        ->assertSee('Enterprise')
        ->assertSee('Cancel subscription')
        ->assertSee('Access until');
});

it('shows subscribe buttons when subscription is not active', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Subscribe')
        ->assertDontSee('Your current plan')
        ->assertDontSee('Cancel subscription');
});

it('shows not offered state when plan does not support the default billing period', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Quarterly Only',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Quarterly Only')
        ->assertSee('Not offered');
});

it('excludes zero-price plans from the physio preview payload', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Growth',
        'price' => 30.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: true,
    );

    $names = collect($payload['plans'])->pluck('name')->all();

    expect($names)->toBe(['Growth']);
});

it('shows an empty state when only zero-price plans exist', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('No plans available')
        ->assertDontSee('Free Tier');
});
