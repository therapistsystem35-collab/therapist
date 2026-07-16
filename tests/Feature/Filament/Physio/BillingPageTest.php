<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\TherapistPaymentsTable;
use App\Filament\Physio\Pages\Billing;
use Illuminate\Support\Carbon;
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
        ->assertSee('Billing & Usage')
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

it('shows matching payment count that follows status filter and clears back to defaults', function (): void {
    $user = physioBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Count Honesty Physio Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'invoice_number' => 'INV-COUNT-PAID',
    ]);
    Payment::factory()->failed()->create([
        'subscription_id' => $subscription->id,
        'invoice_number' => 'INV-COUNT-FAILED',
    ]);

    $this->actingAs($user);

    Livewire::test(TherapistPaymentsTable::class)
        ->assertSee('2 payments')
        ->set('paymentStatusFilter', 'paid')
        ->assertSee('1 matching')
        ->assertSee('2 total (unfiltered)')
        ->assertSee('INV-COUNT-PAID')
        ->assertDontSee('INV-COUNT-FAILED')
        ->call('clearFilters')
        ->assertSet('paymentStatusFilter', 'all')
        ->assertSee('2 payments')
        ->assertSee('INV-COUNT-FAILED');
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

it('renders usage trend chart payload on the billing page', function (): void {
    Carbon::setTestNow('2026-04-10 12:00:00');

    $user = physioBillingTherapist();

    Patient::factory()->create([
        'therapist_id' => $user->id,
        'created_at' => Carbon::parse('2026-04-09 10:00:00'),
    ]);

    $fileUsage = FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'scan.pdf',
        'file_size' => 1024 * 1024,
        'file_path' => 'patients/1/scan.pdf',
    ]);
    $fileUsage->forceFill([
        'created_at' => Carbon::parse('2026-04-09 11:00:00'),
        'updated_at' => Carbon::parse('2026-04-09 11:00:00'),
    ])->saveQuietly();

    $this->actingAs($user);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('New patients per day (last 30 days)')
        ->assertSee('Storage uploaded per day (last 30 days)')
        ->assertSeeHtml('physio-usage-patients-chart')
        ->assertSeeHtml('physio-usage-storage-chart')
        ->assertSeeHtml('physio-usage-trends-payload')
        ->assertSet('usageTrends.patients.has_data', true)
        ->assertSet('usageTrends.storage.has_data', true);

    Carbon::setTestNow();
});
