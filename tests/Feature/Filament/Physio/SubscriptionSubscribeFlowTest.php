<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('completes demo subscribe checkout from the subscription page', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Checkout Flow Plan',
        'price' => 40.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    $previous = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->call('confirmSubscribe', (int) $plan->id, 3)
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed')
        ->assertDispatched('close-subscribe-modal')
        ->assertSee('Checkout Flow Plan');

    $latest = Subscription::query()
        ->where('therapist_id', $user->id)
        ->orderByDesc('id')
        ->first();

    $previous->refresh();
    $user->therapistProfile?->refresh();

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(3),
    );

    $payment = Payment::query()->where('subscription_id', $latest?->id)->first();

    expect($latest)->not->toBeNull()
        ->and($latest?->status)->toBe(SubscriptionStatus::Active)
        ->and($latest?->duration)->toBe(3)
        ->and($previous->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($user->therapistProfile?->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($payment?->payment_provider)->toBe(DemoSubscriptionPaymentGateway::PROVIDER)
        ->and($payment?->status)->toBe(PaymentStatus::Paid)
        ->and($payment?->invoice_number)->toStartWith('INV-')
        ->and($payment?->notes)->toContain('Demo payment')
        ->and($payment?->provider_response['plan_name'] ?? null)->toBe('Checkout Flow Plan');

    Carbon::setTestNow();
});

it('rejects subscribe for an invalid billing period', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create([
        'price' => 40.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->call('confirmSubscribe', (int) $plan->id, 99)
        ->assertHasErrors();
});
