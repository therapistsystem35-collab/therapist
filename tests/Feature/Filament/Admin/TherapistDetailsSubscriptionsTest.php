<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

it('renders subscription history section on therapist details page', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Professional Plan']);

    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'total_price' => 149.99,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSuccessful()
        ->assertSee('Subscription history')
        ->assertSee('Professional Plan')
        ->assertSee('$149.99')
        ->assertSee('Recorded');
});

it('filters therapist subscriptions by status', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Cancelled Plan']);

    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'cancelled_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->set('subscriptionStatusFilter', 'cancelled')
        ->assertSee('Cancelled Plan')
        ->assertSee('Cancelled')
        ->set('subscriptionStatusFilter', 'active')
        ->assertDontSee('Cancelled Plan');
});

it('paginates therapist subscriptions', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paged Plan']);

    Subscription::factory()->count(12)->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('subscriptionPerPage', 10)
        ->assertSee('Paged Plan');
});
