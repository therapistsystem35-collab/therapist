<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

// The close-out fixes: old payments, lost callbacks, apply now, refunds, double payments, amounts.
// The seven money rules are checked after every case.
beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
    ]);
    $this->travelTo('2026-12-13 12:00:00');
});

afterEach(function (): void {
    expect(array_filter(app(SubscriptionMoneyCheck::class)->violations()))->toBe([]);
});

/** Starts a real checkout through the API and returns the payment reference. */
function closeStart(User $user, $plan): string
{
    checkout($user, $plan)->assertOk();

    return (string) WhishPaymentIntent::query()->where('initiated_by_user_id', $user->id)->latest('id')->value('external_id');
}

function closeRecheck(): void
{
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();
}

function closeIntent(string $reference): WhishPaymentIntent
{
    return WhishPaymentIntent::query()->where('external_id', $reference)->firstOrFail();
}

function closeAssignPlan(User $admin, User $user, $plan): void
{
    test()->actingAs($admin);
    app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $user->therapistProfile->id,
        therapistUserId: (int) $user->id,
        planId: (int) $plan->id,
        durationMonths: 1,
    ));
}

function activePlanId(User $user): int
{
    return (int) Subscription::query()->where('therapist_id', $user->id)->where('status', 'active')->sole()->plan_id;
}

// ─── X04 / X39: an older payment never replaces a plan the admin assigned ───

it('X04 does not apply a payment made before the admin assigned a plan, and raises the task', function (): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    $other = payablePlan(60.0);
    $statuses = [];
    fakeWhish($statuses);
    $reference = closeStart($user, $plan);

    $this->travel(5)->minutes();
    closeAssignPlan($admin, $user, $other);
    $adminEnd = endsAt($profile);

    $statuses[$reference] = 'success';
    closeRecheck();
    closeRecheck();

    $intent = closeIntent($reference);
    expect(endsAt($profile))->toBe($adminEnd)
        ->and(activePlanId($user))->toBe((int) $other->id)
        ->and($intent->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($intent->payment_id)->toBeNull()
        ->and($intent->context['needs_review']['reason'])->toBe('plan_changed')
        ->and(noticesFor($admin)->pluck('message')->implode(' '))->toContain($reference)
        ->and(noticesFor($user)->pluck('message')->implode(' '))->toContain($reference)
        ->and(noticesFor($user))->toHaveCount(1);
});

it('X39 makes a new link instead of handing back one from before the admin assigned a plan', function (): void {
    [$user, , $plan] = payingTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $old = closeStart($user, $plan);

    // Within the hour a link is normally reused; cancelling reopens buying after the assignment.
    $this->travel(5)->minutes();
    closeAssignPlan(User::factory()->admin()->create(), $user, payablePlan(60.0));
    $this->actingAs($user->fresh())->postJson('/api/physio/subscription/cancel')->assertOk();
    $new = closeStart($user->fresh(), $plan);

    expect($new)->not->toBe($old);
});

it('X04 still applies a link made after the admin assigned the plan', function (): void {
    [$user, $profile] = payingTherapist('2026-12-16 12:00:00');
    $assigned = payablePlan(60.0);
    closeAssignPlan(User::factory()->admin()->create(), $user, $assigned);
    $statuses = [];
    fakeWhish($statuses);

    $this->travelTo('2027-01-08 12:00:00');
    $reference = closeStart($user->fresh(), $assigned);
    $statuses[$reference] = 'success';
    closeRecheck();

    expect(endsAt($profile))->toBe('2027-02-11 12:00:00');
});
