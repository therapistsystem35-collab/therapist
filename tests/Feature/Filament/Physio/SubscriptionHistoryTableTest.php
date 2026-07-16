<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\SubscriptionHistoryTable;
use Livewire\Livewire;

function physioHistoryTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

it('renders subscription history for the authenticated therapist', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'History Professional']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 3,
        'total_price' => 120.00,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->assertSuccessful()
        ->assertSee('History Professional')
        ->assertSee('$120')
        ->assertSee('Active')
        ->assertSee('Newest first')
        ->assertSee('All dates')
        ->assertSee('All records');
});

it('includes validity days rows in subscription history', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Mixed History Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 50.00,
    ]);

    AddValidityDay::factory()->create([
        'therapist_id' => $user->id,
        'therapist_profile_id' => (int) $user->therapistProfile?->id,
        'days' => 7,
        'notes' => 'Cancellation grace period — 7 days to renew or subscribe',
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->assertSuccessful()
        ->assertSee('Mixed History Plan')
        ->assertSee('Validity days')
        ->assertSee('Granted')
        ->assertSee('7 days')
        ->assertSeeHtml('physio-subscription-history__note-btn')
        ->assertSee('Validity days note');
});

it('filters subscription history to subscriptions only', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Only Subscriptions Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    AddValidityDay::factory()->create([
        'therapist_id' => $user->id,
        'therapist_profile_id' => (int) $user->therapistProfile?->id,
        'days' => 3,
        'notes' => 'Manual extension',
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionRecordTypeFilter', 'subscriptions')
        ->assertSee('Only Subscriptions Plan')
        ->assertDontSee('Granted');
});

it('filters subscription history to validity days only', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Hidden Subscription Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    AddValidityDay::factory()->create([
        'therapist_id' => $user->id,
        'therapist_profile_id' => (int) $user->therapistProfile?->id,
        'days' => 5,
        'notes' => 'Extra validity',
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionRecordTypeFilter', 'validity_days')
        ->assertSee('Validity days')
        ->assertSee('5 days')
        ->assertDontSee('Hidden Subscription Plan');
});

it('does not show another therapist subscriptions', function (): void {
    $user = physioHistoryTherapist();
    $otherUser = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Other Therapist Secret Plan']);

    Subscription::factory()->create([
        'therapist_id' => $otherUser->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->assertSuccessful()
        ->assertSee('No subscription history yet.')
        ->assertDontSee('Other Therapist Secret Plan');
});

it('filters subscription history by date', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Filtered Date Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'total_price' => 11.00,
        'created_at' => now()->subDays(4),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'total_price' => 22.00,
        'created_at' => now()->subDay(),
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionDateFilter', now()->subDays(4)->format('Y-m-d'))
        ->assertSee('Filtered Date Plan')
        ->assertSee('$11')
        ->assertDontSee('$22');
});

it('orders subscription history oldest first', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Ordered Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'total_price' => 10.00,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'total_price' => 20.00,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionOrderFilter', 'oldest')
        ->assertSeeInOrder(['$10', '$20']);
});

it('paginates subscription history', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paged History Plan']);

    Subscription::factory()->count(12)->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->assertSet('subscriptionPerPage', 10)
        ->assertSee('Paged History Plan');
});

it('shows empty state when filters match no rows', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Only Today Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'created_at' => now(),
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionDateFilter', now()->subDays(10)->format('Y-m-d'))
        ->assertSee('No records match the selected filters.');
});

it('clears subscription history filters back to defaults', function (): void {
    $user = physioHistoryTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Clear History Plan']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionHistoryTable::class)
        ->set('subscriptionRecordTypeFilter', 'validity_days')
        ->set('subscriptionOrderFilter', 'oldest')
        ->set('subscriptionPerPage', 25)
        ->assertDontSee('Clear History Plan')
        ->call('clearFilters')
        ->assertSet('subscriptionRecordTypeFilter', 'all')
        ->assertSet('subscriptionOrderFilter', 'newest')
        ->assertSet('subscriptionDateFilter', 'all')
        ->assertSet('subscriptionPerPage', 10)
        ->assertSee('Clear History Plan');
});
