<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\TherapistSubscriptionHistoryTable;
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
        ->assertSee('Extend subscription')
        ->assertSee('Professional Plan')
        ->assertSee('$149.99')
        ->assertSee('Active');
});

it('filters therapist subscriptions by status', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'History Cancelled Plan']);

    Subscription::factory()->cancelled()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($admin);

    Livewire::test(TherapistSubscriptionHistoryTable::class, [
        'therapistUserId' => $profile->user_id,
    ])
        ->set('subscriptionStatusFilter', 'cancelled')
        ->assertSee('History Cancelled Plan')
        ->assertSee('Cancelled')
        ->set('subscriptionStatusFilter', 'active')
        ->assertDontSee('History Cancelled Plan');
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

    Livewire::test(TherapistSubscriptionHistoryTable::class, [
        'therapistUserId' => $profile->user_id,
    ])
        ->assertSee('Paged Plan');
});

it('refreshes subscription history when therapist-subscriptions-changed is dispatched', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Fresh Plan']);

    $this->actingAs($admin);

    $table = Livewire::test(TherapistSubscriptionHistoryTable::class, [
        'therapistUserId' => $profile->user_id,
    ])
        ->assertSee('No subscriptions recorded for this therapist yet.');

    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    $table
        ->dispatch('therapist-subscriptions-changed')
        ->assertSee('Fresh Plan')
        ->assertSee('Active');
});

it('clears subscription history filters and resets to page one', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $activePlan = SubscriptionPlan::factory()->create(['name' => 'Clear Active Plan']);
    $cancelledPlan = SubscriptionPlan::factory()->create(['name' => 'Clear Cancelled Plan']);

    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $activePlan->id,
    ]);
    Subscription::factory()->cancelled()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $cancelledPlan->id,
    ]);

    $this->actingAs($admin);

    Livewire::test(TherapistSubscriptionHistoryTable::class, [
        'therapistUserId' => $profile->user_id,
    ])
        ->set('subscriptionSearch', 'Clear Cancelled')
        ->set('subscriptionStatusFilter', 'cancelled')
        ->assertSee('Clear Cancelled Plan')
        ->assertDontSee('Clear Active Plan')
        ->call('clearFilters')
        ->assertSet('subscriptionSearch', '')
        ->assertSet('subscriptionStatusFilter', 'all')
        ->assertSee('Clear Active Plan')
        ->assertSee('Clear Cancelled Plan');
});
