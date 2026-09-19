<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription as SubscriptionPage;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function physioCancelFlowTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(30),
    ]);

    return $user;
}

it('cancels the therapist subscription from the subscription page', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = physioCancelFlowTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Cancel Flow Plan',
        'price' => 79.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $subscription = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 79.00,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->call('cancelSubscription')
        ->assertHasNoErrors()
        ->assertDispatched('therapist-subscriptions-changed')
        ->assertDispatched('close-cancel-subscription-modal');

    $subscription->refresh();
    $user->therapistProfile?->refresh();

    $validityDay = AddValidityDay::query()->where('therapist_id', $user->id)->first();

    expect($subscription->cancelled_at)->not->toBeNull()
        ->and($subscription->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($user->therapistProfile?->subscription_ends_at?->toDateTimeString())
        ->toBe(now()->addDays(TherapistSubscriptionCancellationService::CANCELLATION_GRACE_DAYS)->toDateTimeString())
        ->and($validityDay)->not->toBeNull()
        ->and($validityDay?->days)->toBe(TherapistSubscriptionCancellationService::CANCELLATION_GRACE_DAYS)
        ->and($validityDay?->notes)->toContain('Cancellation grace period')
        ->and($validityDay?->from_date?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($validityDay?->to_date?->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(1);

    Carbon::setTestNow();
});

it('shows cancelled status in history after cancellation', function (): void {
    $user = physioCancelFlowTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'History Cancel Plan',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->call('cancelSubscription')
        ->assertSee('Cancelled')
        ->assertSee('Your plan was cancelled')
        ->assertDontSee('You can cancel anytime');
});

it('shows cancel confirmation copy in the page markup', function (): void {
    $user = physioCancelFlowTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Modal Copy Plan',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Another Plan',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->assertSuccessful()
        ->assertSee('Cancel subscription')
        ->assertSee('What happens when you cancel')
        ->assertSee('You will lose any remaining days from your current paid subscription period.')
        ->assertSee('Confirm cancellation')
        ->assertSee('Subscribe');
});

it('shows subscribe buttons even when subscription access is active', function (): void {
    $user = physioCancelFlowTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Always Subscribe Plan',
        'price' => 59.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->assertSuccessful()
        ->assertSee('Renewal locked')
        ->assertSeeHtml('syncGateFromWire');
});

it('unlocks renewal after cancel so subscribe is available without a full refresh', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = physioCancelFlowTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Post Cancel Plan',
        'price' => 59.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Another Plan',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(SubscriptionPage::class)
        ->assertSee('Renewal locked')
        ->assertSet('subscribeLocked', true)
        ->call('cancelSubscription')
        ->assertHasNoErrors()
        ->assertSet('subscribeLocked', false)
        ->assertDontSee('Renewal locked')
        ->assertSee('Subscribe')
        ->assertSeeHtml('therapist-subscriptions-changed.window');

    Carbon::setTestNow();
});

it('does not render bare wire:click.stop on subscription modals', function (): void {
    $user = physioCancelFlowTherapist();
    SubscriptionPlan::factory()->create([
        'name' => 'Modal Wire Plan',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($user);

    $html = Livewire::test(SubscriptionPage::class)
        ->assertSuccessful()
        ->html();

    expect($html)
        ->toContain('x-on:click.stop')
        ->not->toContain('wire:click.stop');
});
