<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminPaymentsTable;
use App\Filament\Admin\Pages\Billing;
use Livewire\Livewire;

function adminBillingTherapist(array $userOverrides = []): User
{
    $user = User::factory()->therapist()->create(array_merge([
        'middle_name' => null,
    ], $userOverrides));
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

function actingAsAdminUser(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

it('renders admin billing stats and payment rows from the payments table', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist([
        'first_name' => 'Maya',
        'last_name' => 'Chen',
        'email' => 'maya.chen@example.com',
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Admin Billing Professional']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 99.00,
        'invoice_number' => 'INV-ADMIN-001',
    ]);

    Payment::factory()->failed()->create([
        'subscription_id' => $subscription->id,
        'amount' => 49.00,
        'invoice_number' => 'INV-ADMIN-FAILED',
    ]);

    Livewire::test(Billing::class)
        ->assertSuccessful()
        ->assertSee('Billing')
        ->assertSee('Total paid')
        ->assertSee('$99 USD')
        ->assertSee('Paid payments')
        ->assertSee('1')
        ->assertSee('Failed payments')
        ->assertSet('billingStats.outstanding_count', 0);

    Livewire::test(AdminPaymentsTable::class)
        ->assertSuccessful()
        ->assertSee('Maya Chen')
        ->assertSee('maya.chen@example.com')
        ->assertSee('Admin Billing Professional')
        ->assertSee('$99 USD')
        ->assertSee('Paid')
        ->assertSee('Failed');
});

it('filters admin payments by therapist search', function (): void {
    actingAsAdminUser();

    $visibleTherapist = adminBillingTherapist([
        'first_name' => 'Visible',
        'last_name' => 'Therapist',
        'email' => 'visible.therapist@example.com',
    ]);

    $hiddenTherapist = adminBillingTherapist([
        'first_name' => 'Hidden',
        'last_name' => 'Therapist',
        'email' => 'hidden.therapist@example.com',
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Search Filter Plan']);

    $visibleSubscription = Subscription::factory()->create([
        'therapist_id' => $visibleTherapist->id,
        'plan_id' => $plan->id,
    ]);

    $hiddenSubscription = Subscription::factory()->create([
        'therapist_id' => $hiddenTherapist->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $visibleSubscription->id,
        'invoice_number' => 'INV-VISIBLE-SEARCH',
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $hiddenSubscription->id,
        'invoice_number' => 'INV-HIDDEN-SEARCH',
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->set('paymentSearch', 'visible.therapist@example.com')
        ->assertSee('INV-VISIBLE-SEARCH')
        ->assertDontSee('INV-HIDDEN-SEARCH');
});

it('filters admin payments by status and plan', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist();
    $includedPlan = SubscriptionPlan::factory()->create(['name' => 'Included Admin Plan']);
    $excludedPlan = SubscriptionPlan::factory()->create(['name' => 'Excluded Admin Plan']);

    $includedSubscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $includedPlan->id,
    ]);

    $excludedSubscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $excludedPlan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $includedSubscription->id,
        'invoice_number' => 'INV-STATUS-PAID',
    ]);

    Payment::factory()->failed()->create([
        'subscription_id' => $excludedSubscription->id,
        'invoice_number' => 'INV-STATUS-FAILED',
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->set('paymentStatusFilter', 'paid')
        ->set('paymentPlanFilter', (string) $includedPlan->id)
        ->assertSee('INV-STATUS-PAID')
        ->assertDontSee('INV-STATUS-FAILED');
});

it('paginates admin payments — page 1 shows first 25 rows, page 2 shows the remainder', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Pagination Plan']);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    // Create 26 payments — one more than PER_PAGE — to force a second page.
    // Stagger paid_at so the sort order (COALESCE(paid_at, created_at) DESC)
    // is deterministic: INV-PAGE-26 is newest (page 1) and INV-PAGE-01 is
    // oldest (page 2).
    foreach (range(1, 26) as $index) {
        Payment::factory()->paid()->create([
            'subscription_id' => $subscription->id,
            'invoice_number' => 'INV-PAGE-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            'paid_at' => now()->subSeconds(26 - $index),
        ]);
    }

    Livewire::test(AdminPaymentsTable::class)
        ->assertSee('INV-PAGE-26')
        ->assertDontSee('INV-PAGE-01')
        ->call('gotoPage', 2)
        ->assertSee('INV-PAGE-01')
        ->assertDontSee('INV-PAGE-26');
});

it('truncates long therapist and plan names in admin payment rows', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist([
        'first_name' => 'VeryLongFirstNameThatShouldBeTruncated',
        'last_name' => 'VeryLongLastNameThatShouldBeTruncated',
        'email' => 'verylongemailaddressthatshouldbetruncated@example.com',
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Enterprise Premium Unlimited Professional Plus Plan Name',
    ]);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'invoice_number' => 'INV-TRUNCATE-TEST',
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->assertSee('VeryLongFirstNameThatShouldBeTruncat...')
        ->assertSee('verylongemailaddressthatshouldbe...')
        ->assertSee('Enterprise Premium Unlimited...')
        ->assertSee('INV-TRUNCATE-TEST');
});

it('shows empty state when no payments exist', function (): void {
    actingAsAdminUser();

    Livewire::test(AdminPaymentsTable::class)
        ->assertSuccessful()
        ->assertSee('No payments yet.');
});

it('shows matching payment count that follows filters and labels the unfiltered total', function (): void {
    actingAsAdminUser();

    $visibleTherapist = adminBillingTherapist([
        'first_name' => 'Count',
        'last_name' => 'Visible',
        'email' => 'count.visible@example.com',
    ]);
    $hiddenTherapist = adminBillingTherapist([
        'first_name' => 'Count',
        'last_name' => 'Hidden',
        'email' => 'count.hidden@example.com',
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Count Honesty Plan']);

    $visibleSubscription = Subscription::factory()->create([
        'therapist_id' => $visibleTherapist->id,
        'plan_id' => $plan->id,
    ]);
    $hiddenSubscription = Subscription::factory()->create([
        'therapist_id' => $hiddenTherapist->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create(['subscription_id' => $visibleSubscription->id]);
    Payment::factory()->paid()->create(['subscription_id' => $hiddenSubscription->id]);
    Payment::factory()->failed()->create(['subscription_id' => $hiddenSubscription->id]);

    Livewire::test(AdminPaymentsTable::class)
        ->assertSee('3 payments')
        ->set('paymentStatusFilter', 'paid')
        ->assertSee('2 matching')
        ->assertSee('3 total (unfiltered)')
        ->call('clearFilters')
        ->assertSee('3 payments')
        ->assertDontSee('total (unfiltered)');
});

it('lets an admin update a payment amount from the billing table', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist([
        'first_name' => 'Amount',
        'last_name' => 'Editor',
        'email' => 'amount.editor@example.com',
    ]);
    $plan = SubscriptionPlan::factory()->create(['name' => 'Amount Edit Plan']);
    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    $payment = Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 99.00,
        'invoice_number' => 'INV-AMOUNT-EDIT',
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->assertSee('Edit amount')
        ->assertSee('$99 USD')
        ->call('submitEditAmountFromClient', (int) $payment->id, [
            'amount' => '150.50',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-payment-amount-modal')
        ->assertDispatched('admin-payment-amount-updated')
        ->assertSee('$150.50 USD')
        ->assertDontSee('$99 USD');

    $payment->refresh();

    expect((float) $payment->amount)->toBe(150.5);

    expect(\App\Domains\System_Loggings\Models\AuditLog::query()
        ->where('action', 'payment.amount_updated')
        ->where('entity_id', $payment->id)
        ->exists())->toBeTrue();
});

it('rejects a negative payment amount from the billing table', function (): void {
    actingAsAdminUser();

    $therapist = adminBillingTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Amount Validation Plan']);
    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    $payment = Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 40.00,
        'invoice_number' => 'INV-AMOUNT-INVALID',
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->call('submitEditAmountFromClient', (int) $payment->id, [
            'amount' => '-1',
        ])
        ->assertHasErrors(['editData.amount'])
        ->assertNotDispatched('close-edit-payment-amount-modal');

    expect((float) $payment->fresh()->amount)->toBe(40.0);
});

it('forbids a therapist from updating a payment amount', function (): void {
    $therapist = User::factory()->therapist()->create();
    test()->actingAs($therapist);

    $payment = Payment::factory()->paid()->create([
        'amount' => 25.00,
    ]);

    Livewire::test(AdminPaymentsTable::class)
        ->call('submitEditAmountFromClient', (int) $payment->id, [
            'amount' => '80.00',
        ])
        ->assertForbidden();

    expect((float) $payment->fresh()->amount)->toBe(25.0);
});
