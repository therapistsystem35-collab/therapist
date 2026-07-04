<?php

declare(strict_types=1);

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
        ->assertSee('Recorded')
        ->assertSee('Newest first')
        ->assertSee('All dates');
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
        ->assertSee('No subscriptions match the selected filters.');
});
