<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\TherapistPaymentsTable;
use App\Filament\Physio\Pages\Billing;
use Livewire\Livewire;

function physioBillingTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

it('renders billing stats and payment rows for the authenticated therapist', function (): void {
    $user = physioBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Billing Professional']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'total_price' => 99.00,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 99.00,
        'invoice_number' => 'INV-BILL-001',
    ]);

    Payment::factory()->failed()->create([
        'subscription_id' => $subscription->id,
        'amount' => 49.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('Total paid')
        ->assertSee('$99 USD')
        ->assertSee('Paid payments')
        ->assertSee('1')
        ->assertSee('Failed payments')
        ->assertSee('Outstanding')
        ->assertSee('Payment history');

    Livewire::test(TherapistPaymentsTable::class)
        ->assertSuccessful()
        ->assertSee('Billing Professional')
        ->assertSee('$99 USD')
        ->assertSee('Paid')
        ->assertSee('INV-BILL-001')
        ->assertSee('Failed');
});

it('does not show another therapist payments', function (): void {
    $user = physioBillingTherapist();
    $otherUser = physioBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Other Therapist Secret Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $otherUser->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 120.00,
        'invoice_number' => 'INV-SECRET-999',
    ]);

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('$0 USD');

    Livewire::test(TherapistPaymentsTable::class)
        ->assertSuccessful()
        ->assertSee('No payments yet.')
        ->assertDontSee('Other Therapist Secret Plan')
        ->assertDontSee('INV-SECRET-999');
});

it('filters payments by status', function (): void {
    $user = physioBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Filtered Billing Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 80.00,
        'invoice_number' => 'INV-PAID-ONLY',
    ]);

    Payment::factory()->failed()->create([
        'subscription_id' => $subscription->id,
        'amount' => 20.00,
        'invoice_number' => 'INV-FAILED-ONLY',
    ]);

    $this->actingAs($user);

    Livewire::test(TherapistPaymentsTable::class)
        ->set('paymentStatusFilter', 'paid')
        ->assertSee('INV-PAID-ONLY')
        ->assertDontSee('INV-FAILED-ONLY');
});

it('shows empty state when therapist has no payments', function (): void {
    $user = physioBillingTherapist();

    $this->actingAs($user);

    Livewire::test(TherapistPaymentsTable::class)
        ->assertSuccessful()
        ->assertSee('No payments yet.');
});

it('calculates outstanding count from pending and overdue payments', function (): void {
    $user = physioBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Outstanding Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->pending()->create([
        'subscription_id' => $subscription->id,
        'amount' => 30.00,
    ]);

    Payment::factory()->overdue()->create([
        'subscription_id' => $subscription->id,
        'amount' => 40.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSet('billingStats.outstanding_count', 2);
});
