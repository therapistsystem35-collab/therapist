<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

// Scenarios not covered elsewhere. The seven money rules are checked after every one.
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

/** A paying therapist whose first end date has a stated reason, as every real one does. */
function gapTherapist(string $endsAt): array
{
    return EndDateChangeReason::because(EndDateChangeReason::ADMIN_NEW_THERAPIST, fn (): array => payingTherapist($endsAt));
}

/** Buys through the real endpoint and returns the external id of the link it made. */
function gapStartPayment(User $user, $plan, int $months = 1): string
{
    $response = checkout($user->refresh(), $plan, $months);
    expect($response->status())->toBe(200, (string) $response->getContent());

    return (string) WhishPaymentIntent::query()->where('initiated_by_user_id', $user->id)->latest('id')->value('external_id');
}

function gapRecheck(): void
{
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();
}

function gapCanWrite(User $user): bool
{
    return test()->actingAs($user->fresh())->postJson('/api/physio/exercises', [])->status() === 422;
}

function gapGiftDays(User $user, $profile, int $days): void
{
    app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
        therapistProfileId: (int) $profile->id, therapistUserId: (int) $user->id, days: $days, notes: 'gift',
    ));
}

it('A03 is not open 8 days before the end', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-20 18:00:00');
    $this->travelTo('2026-12-12 12:00:00');
    fakeWhish();

    checkout($user, $plan)->assertStatus(422);

    expect(WhishPaymentIntent::query()->count())->toBe(0)->and(endsAt($profile))->toBe('2026-12-20 18:00:00');
});

it('A10 A11 closes the window after a renewal and adds the next one on top', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-20 12:00:00');
    $statuses = [];
    fakeWhish($statuses);

    $statuses[gapStartPayment($user, $plan)] = 'success';
    gapRecheck();
    expect(endsAt($profile))->toBe('2027-01-19 12:00:00');
    checkout($user->refresh(), $plan)->assertStatus(422);

    $this->travelTo('2027-01-13 12:00:00');
    $statuses[gapStartPayment($user, $plan)] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-02-18 12:00:00')->and(Payment::query()->count())->toBe(2);
});

it('A12 starts on the confirmation day when a payment made in grace is confirmed after it', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-11 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);

    $this->travelTo('2026-12-15 12:00:00');
    $statuses[$id] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-14 12:00:00');
});

it('B07 keeps full access and renewal on each grace day', function (string $endsAt): void {
    [$user, $profile] = gapTherapist($endsAt);

    $data = $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()->json('data');

    expect(gapCanWrite($user))->toBeTrue()
        ->and($data['subscribe_locked'])->toBeFalse()
        ->and(endsAt($profile))->toBe($endsAt);
})->with([
    'grace day 1' => ['2026-12-13 01:00:00'],
    'grace day 2' => ['2026-12-12 01:00:00'],
    'grace day 3' => ['2026-12-10 13:00:00'],
]);

it('B10 cancelled then grace then read only', function (): void {
    [$user, $profile] = gapTherapist('2026-12-14 12:00:00');
    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')->assertOk();

    $this->travelTo('2026-12-16 12:00:00');
    expect(gapCanWrite($user))->toBeTrue();

    $this->travelTo('2026-12-18 12:00:00');
    expect(gapCanWrite($user))->toBeFalse()->and(endsAt($profile))->toBe('2026-12-14 12:00:00');
});

it('B03 a paid plan bought during the trial starts today', function (): void {
    [$user, $profile] = gapTherapist('2026-12-23 12:00:00');
    Subscription::query()->where('therapist_id', $user->id)->firstOrFail()->plan->forceFill(['is_free_trial' => true, 'price' => 0])->save();
    $paid = payablePlan(30.0);
    $statuses = [];
    fakeWhish($statuses);

    $statuses[gapStartPayment($user, $paid)] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-12 12:00:00');
});

it('B12 F01 gift days move the end date with no payment and no revenue', function (int $days, string $expected): void {
    [$user, $profile] = gapTherapist('2026-12-20 12:00:00');

    gapGiftDays($user, $profile, $days);

    expect(endsAt($profile))->toBe($expected)->and(Payment::query()->where('amount', '>', 0)->count())->toBe(0);
})->with([
    'one month' => [30, '2027-01-19 12:00:00'],
    'three months' => [90, '2027-03-20 12:00:00'],
]);

it('D03 activates on the re-check after being pending, and D04 never while it stays pending', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);

    gapRecheck();
    expect(endsAt($profile))->toBe('2026-12-16 12:00:00');

    $statuses[$id] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-15 12:00:00');
});

it('D04 leaves the plan alone when a link is never paid and lets a new one be made', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    fakeWhish();
    $first = gapStartPayment($user, $plan);

    $this->travelTo('2026-12-21 12:00:00');
    gapRecheck();

    expect(gapStartPayment($user, $plan))->not->toBe($first)
        ->and(endsAt($profile))->toBe('2026-12-16 12:00:00')
        ->and(Payment::query()->count())->toBe(0);
});

it('D12 does not apply an old link paid after a newer one, and tells both sides', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    $statuses = [];
    fakeWhish($statuses);
    $old = gapStartPayment($user, $plan);
    $this->travelTo('2026-12-13 14:00:00');
    $new = gapStartPayment($user, $plan);

    $statuses[$new] = 'success';
    gapRecheck();
    $statuses[$old] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-15 12:00:00')
        ->and(noticesFor($admin))->not->toBeEmpty()
        ->and(noticesFor($user)->count())->toBeGreaterThan(1);
});

it('X03 adds both when the admin gives days while a payment is open', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);

    gapGiftDays($user, $profile, 10);
    $statuses[$id] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-25 12:00:00');
});

it('X04 a payment confirmed after an admin assigned another plan replaces that plan (known limit)', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $other = payablePlan(60.0);
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);

    app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id, therapistUserId: (int) $user->id, planId: (int) $other->id, durationMonths: 1,
    ));
    $statuses[$id] = 'success';
    gapRecheck();

    $current = Subscription::query()->where('therapist_id', $user->id)->where('status', 'active')->sole();
    expect((int) $current->plan_id)->toBe((int) $plan->id);
});

it('X05 still gives the days to a therapist deactivated after paying', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);

    $user->forceFill(['is_active' => false])->save();
    $statuses[$id] = 'success';
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-15 12:00:00');
});

it('X06 does not take days back when Whish later reports a paid link as failed (no refund handling)', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $id = gapStartPayment($user, $plan);
    $statuses[$id] = 'success';
    gapRecheck();

    $statuses[$id] = 'failed';
    app(WhishCheckoutService::class)->handleFailureCallback($id);
    gapRecheck();

    expect(endsAt($profile))->toBe('2027-01-15 12:00:00');
});

it('X07 a failed payment can be followed by a new one that works', function (): void {
    [$user, $profile, $plan] = gapTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $failed = gapStartPayment($user, $plan);
    $statuses[$failed] = 'failed';
    gapRecheck();

    $second = gapStartPayment($user, $plan);
    $statuses[$second] = 'success';
    gapRecheck();

    expect($second)->not->toBe($failed)->and(endsAt($profile))->toBe('2027-01-15 12:00:00');
});

it('X08 cancelling twice changes nothing the second time', function (): void {
    [$user, $profile] = gapTherapist('2027-02-01 12:00:00');

    $this->actingAs($user)->postJson('/api/physio/subscription/cancel')->assertOk();
    $second = $this->actingAs($user->fresh())->postJson('/api/physio/subscription/cancel');

    expect($second->status())->toBeLessThan(500)->and(endsAt($profile))->toBe('2027-02-01 12:00:00');
});

it('B01 B02 a new or trial therapist has full access and may choose a paid plan', function (string $endsAt, bool $trial): void {
    [$user, $profile] = gapTherapist($endsAt);
    if ($trial) {
        Subscription::query()->where('therapist_id', $user->id)->firstOrFail()->plan->forceFill(['is_free_trial' => true, 'price' => 0])->save();
    }

    $data = $this->actingAs($user->fresh())->getJson('/api/physio/subscription')->assertOk()->json('data');

    expect(gapCanWrite($user))->toBeTrue()
        // A trial can always be bought over; a paid plan 30 days out is not open yet.
        ->and($data['subscribe_locked'])->toBe(! $trial)
        ->and(endsAt($profile))->toBe($endsAt)
        ->and(Payment::query()->count())->toBe(0);
})->with([
    'B01 new therapist' => ['2027-01-12 12:00:00', false],
    'B02 first trial day' => ['2026-12-27 12:00:00', true],
    'B02 last trial day' => ['2026-12-13 17:00:00', true],
]);
