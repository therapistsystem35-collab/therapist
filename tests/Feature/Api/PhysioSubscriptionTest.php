<?php

declare(strict_types=1);

use App\Core\Support\DisplayDate;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

function subscriptionTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    return $user;
}

it('rejects a guest and a patient from the subscription page', function (): void {
    $this->getJson('/api/physio/subscription')->assertUnauthorized();

    $this->actingAs(User::factory()->patient()->create());
    $this->getJson('/api/physio/subscription')->assertForbidden();
    $this->getJson('/api/physio/subscription/history')->assertForbidden();
    $this->postJson('/api/physio/subscription/cancel')->assertForbidden();
});

it('answers the subscription page and the history in their shape', function (): void {
    $this->actingAs(subscriptionTherapist());

    $this->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'plans_purchase_enabled',
            'subscribe_locked',
            'subscribe_locked_message',
            'account' => ['has_active_subscription', 'current_plan_id'],
            'usage' => ['patients', 'storage'],
            'trends',
            'patient_capacity' => ['base', 'extra', 'effective', 'label'],
            'periods',
            'plans',
            'maximum_yearly_saving',
            'contact_url',
            'whish_flash',
        ]]);

    $this->getJson('/api/physio/subscription/history')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'rows',
            'total',
            'history_total',
            'dates',
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ]]);

    $this->getJson('/api/physio/subscription/history?order=sideways')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order']);
});

it('rejects a checkout without a plan or with an unknown period, and a cancel without a plan', function (): void {
    $this->actingAs(subscriptionTherapist());

    $this->postJson('/api/physio/subscription', ['duration_months' => 7])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id', 'duration_months']);

    $this->postJson('/api/physio/subscription/cancel')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No active plan subscription was found.')
        ->assertJsonValidationErrors(['subscription' => 'No active plan subscription was found.']);
});

/** @return array{0: User, 1: TherapistProfile, 2: SubscriptionPlan} */
function subscribedTherapist(string $endsAt): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => $endsAt,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Current One', 'price' => 25.0, 'is_active' => true, 'has_1_month' => true,
    ]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return [$user, $profile, $plan];
}

it('flags the plan of the latest plan subscription as current', function (): void {
    [$user] = subscribedTherapist(now()->addDays(30)->toDateTimeString());
    SubscriptionPlan::factory()->create(['name' => 'Other One', 'price' => 40.0, 'is_active' => true, 'has_1_month' => true]);

    $plans = collect($this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()->json('data.plans'));

    expect($plans->pluck('is_current', 'name')->only(['Current One', 'Other One'])->all())
        ->toEqual(['Current One' => true, 'Other One' => false]);
});

it('tells when renewal opens while locked and nothing once it is open', function (): void {
    $this->travelTo('2026-07-04 12:00:00');
    [$user] = subscribedTherapist('2026-07-24 12:00:00');
    $this->actingAs($user);

    $this->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.subscribe_locked', true)
        ->assertJsonPath('data.account.subscription_ends_at', Carbon::parse('2026-07-24 12:00:00')->toIso8601String())
        ->assertJsonPath('data.account.renewal_opens_at_label', 'Jul 17, 2026');

    $this->travelTo('2026-07-17 12:00:00');

    $this->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.subscribe_locked', false)
        ->assertJsonPath('data.account.renewal_opens_at_label', null);
});

it('renews the same plan from the end date and shows that date on the thank-you sheet', function (): void {
    config(['services.whish.enabled' => false]);
    $this->travelTo('2026-07-04 12:00:00');
    [$user, $profile, $plan] = subscribedTherapist('2026-07-09 12:00:00');
    $this->actingAs($user);

    $planId = collect($this->getJson('/api/physio/subscription')->json('data.plans'))->firstWhere('name', 'Current One')['id'];

    $label = $this->postJson('/api/physio/subscription', ['plan_id' => $planId, 'duration_months' => 1])
        ->assertOk()
        ->json('data.thank_you.endsAtLabel');

    expect($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe('2026-08-08 12:00:00')
        ->and($label)->toBe($profile->subscription_ends_at?->format(DisplayDate::FORMAT));
});

it('cancels without moving the end date', function (): void {
    $this->travelTo('2026-07-04 12:00:00');
    [$user, $profile] = subscribedTherapist('2026-08-20 12:00:00');

    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')
        ->assertOk()
        ->assertJsonPath('data.ends_at_label', 'Aug 20, 2026');

    expect($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe('2026-08-20 12:00:00');
});
