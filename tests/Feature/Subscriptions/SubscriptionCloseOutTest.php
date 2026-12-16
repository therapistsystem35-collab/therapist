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
        ->and($intent->context['needs_review']['reason'])->toBe('payment_plan_changed')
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

// ─── B12: days without a plan record ───

it('B12 reports days granted by an admin when there is no plan record', function (bool $manualRow): void {
    [$user, , $plan] = payingTherapist('2027-01-05 09:30:00');
    Subscription::query()->where('therapist_id', $user->id)->delete();
    if ($manualRow) {
        Subscription::factory()->create([
            'therapist_id' => $user->id, 'plan_id' => null,
            'plan_json' => ['type' => 'manual_extension', 'days_added' => 23],
        ]);
    }

    $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()
        ->assertJsonPath('data.account.admin_granted', true)
        ->assertJsonPath('data.account.current_plan', null)
        ->assertJsonPath('data.account.subscription_ends_at_label', 'Jan 5, 2027')
        ->assertJsonPath('data.subscribe_locked', false);
})->with(['no rows at all' => false, 'only a manual days row' => true]);

it('B12 does not call a therapist with a plan record admin granted', function (): void {
    [$user] = payingTherapist('2027-01-05 09:30:00');

    $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()->assertJsonPath('data.account.admin_granted', false);
});

// ─── X36: the message and the button agree to the minute ───

it('X36 says the time renewal opens, not only the day', function (string $locale, string $message): void {
    // Seven days before 18:00 on the 20th is 18:00 today.
    [$user, , $plan] = payingTherapist('2026-12-20 18:00:00', $locale);
    $this->withCredentials()->withCookie('tl_locale', $locale)->withHeader('Referer', config('app.url'));

    checkout($user, $plan)->assertUnprocessable()->assertJsonPath('errors.subscription.0', $message);
    $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()
        ->assertJsonPath('data.account.renewal_opens_at_time_label', '6:00 PM');
})->with([
    'en' => ['en', 'Renewal opens on Dec 13, 2026 at 6:00 PM, 7 days before your current plan ends.'],
    'ar' => ['ar', 'يُفتح التجديد في 13 ديسمبر 2026 الساعة 6:00 م، أي قبل 7 أيام من انتهاء خطتك الحالية.'],
]);

// ─── X40 / item 5: a lost callback ───

/** A link whose callback never arrives, on a therapist who may renew today. */
function closeLostLink(array &$statuses): array
{
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    fakeWhish($statuses);

    return [$user, $profile, closeStart($user, $plan)];
}

it('X40 activates a payment whose callback was lost, on a late day', function (int $day): void {
    $statuses = [];
    [, $profile, $reference] = closeLostLink($statuses);

    for ($elapsed = 1; $elapsed < $day; $elapsed++) {
        $this->travelTo(Carbon\Carbon::parse('2026-12-13 12:00:00')->addDays($elapsed));
        closeRecheck();
    }
    $statuses[$reference] = 'success';
    $this->travelTo(Carbon\Carbon::parse('2026-12-13 12:00:00')->addDays($day));
    closeRecheck();

    // Long past the end date, so the month starts on the day it is confirmed.
    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(endsAt($profile))->toBe(now()->addDays(30)->toDateTimeString());
})->with(['day 8' => 8, 'day 29' => 29]);

it('X40 asks Whish only once a day after the first week', function (): void {
    $statuses = [];
    closeLostLink($statuses);
    $this->travelTo('2026-12-22 12:00:00');

    closeRecheck();
    $asked = count(Http::recorded());
    $this->travel(2)->hours();
    closeRecheck();

    expect(count(Http::recorded()))->toBe($asked);

    $this->travel(23)->hours();
    closeRecheck();

    expect(count(Http::recorded()))->toBe($asked + 1);
});

it('X40 closes a link Whish still calls unpaid on day 30, telling nobody', function (): void {
    $statuses = [];
    $admin = User::factory()->admin()->create();
    [$user, , $reference] = closeLostLink($statuses);

    $this->travelTo('2027-01-12 12:00:00');
    closeRecheck();
    $asked = count(Http::recorded());
    $this->travel(2)->days();
    closeRecheck();

    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Failed)
        ->and(count(Http::recorded()))->toBe($asked)
        ->and(noticesFor($admin))->toHaveCount(0)
        ->and(noticesFor($user))->toHaveCount(0);
});

it('X40 raises one admin task when a scheduled status retry remains unknown', function (string $answer): void {
    $statuses = [];
    $admin = User::factory()->admin()->create();
    [, $profile, $reference] = closeLostLink($statuses);
    $statuses[$reference] = $answer;

    $this->travelTo('2027-01-11 12:00:00');
    closeRecheck();
    expect(noticesFor($admin))->toHaveCount(1);

    $this->travelTo('2027-01-12 12:00:00');
    closeRecheck();
    $this->travel(1)->days();
    closeRecheck();

    $intent = closeIntent($reference);
    expect($intent->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($intent->context['needs_review']['reason'])->toBe('payment_status_unknown')
        ->and(noticesFor($admin))->toHaveCount(1)
        ->and(noticesFor($admin)->first()->message)->toContain($reference)->toContain('could not confirm')
        ->and(endsAt($profile))->toBe('2026-12-16 12:00:00');
})->with(['Whish down' => 'unreachable', 'an answer nobody knows' => 'weird']);

it('X40 still activates a closed link if Whish later calls it paid', function (): void {
    $statuses = [];
    [, $profile, $reference] = closeLostLink($statuses);
    $this->travelTo('2027-01-12 12:00:00');
    closeRecheck();

    $statuses[$reference] = 'success';
    app(WhishCheckoutService::class)->handleSuccessCallback($reference);

    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(endsAt($profile))->toBe('2027-02-11 12:00:00');
});

// ─── X38 / item 6: Apply now ───

/** A paid link that could not activate because the plan was switched off. */
function closeStuckPayment(): array
{
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $statuses = [];
    fakeWhish($statuses);
    $reference = closeStart($user, $plan);
    $plan->update(['is_active' => false]);
    $statuses[$reference] = 'success';
    closeRecheck();

    return [$user, $profile, $plan, $reference];
}

function applyNow(User $admin, string $reference)
{
    return test()->actingAs($admin)->postJson("/api/admin/whish-pay/intents/{$reference}/apply");
}

it('X38 applies once the cause is fixed, writes history, and cannot be applied twice', function (): void {
    [$user, $profile, $plan, $reference] = closeStuckPayment();
    $admin = User::factory()->admin()->create();
    expect(endsAt($profile))->toBe('2026-12-16 12:00:00');

    $this->actingAs($admin)->getJson('/api/admin/whish-pay')->assertOk()
        ->assertJsonPath('data.review.0.external_id', $reference)
        ->assertJsonPath('data.selected.can_apply', true);

    $plan->update(['is_active' => true]);
    applyNow($admin, $reference)->assertOk()->assertJsonPath('data.status', 'success');
    applyNow($admin, $reference)->assertUnprocessable();

    $change = App\Domains\Subscriptions\History\EndDateChange::query()->where('therapist_user_id', $user->id)->latest('id')->first();
    expect(endsAt($profile))->toBe('2027-01-15 12:00:00')
        ->and($change->reason)->toBe('whish_payment')
        ->and((int) $change->actor_user_id)->toBe((int) $admin->id)
        ->and(App\Domains\Subscriptions\Models\Payment::query()->count())->toBe(1);
    $this->actingAs($admin)->getJson('/api/admin/whish-pay')->assertJsonPath('data.review', []);
});

it('X38 refuses while the cause is not fixed and keeps the task', function (): void {
    [, $profile, , $reference] = closeStuckPayment();
    $admin = User::factory()->admin()->create();

    applyNow($admin, $reference)->assertUnprocessable()->assertJsonPath('errors.external_id.0', 'Selected plan is invalid or inactive.');

    expect(endsAt($profile))->toBe('2026-12-16 12:00:00')
        ->and(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Error);
    $this->actingAs($admin)->getJson('/api/admin/whish-pay')->assertJsonPath('data.review.0.external_id', $reference);
});

it('X38 keeps the same rules: an admin plan change is still refused', function (): void {
    [$user, , $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    $statuses = [];
    fakeWhish($statuses);
    $reference = closeStart($user, $plan);
    $this->travel(5)->minutes();
    closeAssignPlan($admin, $user, payablePlan(60.0));
    $statuses[$reference] = 'success';
    closeRecheck();

    applyNow($admin, $reference)->assertUnprocessable();

    expect(App\Domains\Subscriptions\Models\Payment::query()->where('transaction_id', $reference)->exists())->toBeFalse();
});

it('X38 does not apply what Whish does not call paid, and is closed to therapists', function (): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    $statuses = [];
    fakeWhish($statuses);
    $reference = closeStart($user, $plan);
    $this->travelTo('2027-01-13 12:00:00');
    $statuses[$reference] = 'unreachable';
    closeRecheck();

    applyNow($admin, $reference)->assertUnprocessable();
    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and(endsAt($profile))->toBe('2026-12-16 12:00:00');

    applyNow($user, $reference)->assertForbidden();
});

// ─── X41 / item 9: Whish says paid without an amount ───

it('re-checks a callback status failure and applies once the provider recovers', function (): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $providerDown = true;
    Http::fake(function ($request) use (&$providerDown) {
        if (str_ends_with($request->url(), '/payment/whish')) {
            return Http::response(['status' => true, 'code' => null, 'data' => ['collectUrl' => 'https://whish.money/pay/callback-retry']]);
        }

        return $providerDown
            ? Http::response('temporarily unavailable', 502)
            : Http::response(['status' => true, 'code' => null, 'data' => ['collectStatus' => 'success', 'amount' => 25, 'currency' => 'USD']]);
    });
    $reference = closeStart($user, $plan);

    $this->get('/whish/callback/success?externalId='.$reference)->assertOk()->assertSeeText('OK');
    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and(endsAt($profile))->toBe('2026-12-16 12:00:00');

    $providerDown = false;
    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();
    expect(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(endsAt($profile))->toBe('2027-01-15 12:00:00');
});

it('alerts admins when the scheduled retry of a failed callback also cannot verify status', function (): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    Http::fake(fn ($request) => str_ends_with($request->url(), '/payment/whish')
        ? Http::response(['status' => true, 'code' => null, 'data' => ['collectUrl' => 'https://whish.money/pay/callback-fail']])
        : Http::response('temporarily unavailable', 502));
    $reference = closeStart($user, $plan);

    $this->get('/whish/callback/success?externalId='.$reference)->assertOk()->assertSeeText('OK');
    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();

    $intent = closeIntent($reference);
    expect($intent->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and($intent->context['needs_review']['reason'])->toBe('payment_status_unknown')
        ->and(noticesFor($admin)->pluck('message')->implode(' '))->toContain($reference)
        ->and(endsAt($profile))->toBe('2026-12-16 12:00:00');
});

it('X41 holds a confirmed payment without amount and currency, then allows one verified admin apply', function (array $reported, bool $verified): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    Http::fake(function ($request) use (&$reported) {
        return str_ends_with($request->url(), '/payment/whish')
            ? Http::response(['status' => true, 'code' => null, 'data' => ['collectUrl' => 'https://whish.money/pay/1']])
            : Http::response(['status' => true, 'code' => null, 'data' => ['collectStatus' => 'success', ...$reported]]);
    });
    $reference = closeStart($user, $plan);
    closeRecheck();

    if (! $verified) {
        expect(endsAt($profile))->toBe('2026-12-16 12:00:00')
            ->and(closeIntent($reference)->status)->toBe(WhishPaymentIntentStatus::Error)
            ->and(closeIntent($reference)->context['needs_review']['reason'])->toBe('payment_amount_unverified');
        $this->actingAs($admin)->getJson("/api/admin/whish-pay?external_id={$reference}")->assertOk()
            ->assertJsonPath('data.selected.can_apply', true)
            ->assertJsonPath('data.selected.amount_verified', false);

        $reported = ['amount' => 25, 'currency' => 'USD'];
        applyNow($admin, $reference)->assertOk()->assertJsonPath('data.status', 'success');
        applyNow($admin, $reference)->assertUnprocessable();
        expect(endsAt($profile))->toBe('2027-01-15 12:00:00');
    } else {
        expect(endsAt($profile))->toBe('2027-01-15 12:00:00');
    }

    $this->actingAs($admin)->getJson("/api/admin/whish-pay?external_id={$reference}")->assertOk()
        ->assertJsonPath('data.selected.amount_verified', true);
    $this->getJson('/api/admin/billing')->assertOk()->assertJsonPath('data.0.amount_verified', true);
})->with([
    'no amount' => [[], false],
    'amount without currency' => [['amount' => 25], false],
    'both, matching' => [['amount' => 25, 'currency' => 'USD'], true],
]);

// ─── Item 8: two payments for one period ───

it('never adds days twice for two paid links, and always raises the task', function (string $secondLink, string $firstPaid): void {
    [$user, $profile, $plan] = payingTherapist('2026-12-16 12:00:00');
    $admin = User::factory()->admin()->create();
    $statuses = [];
    fakeWhish($statuses);
    $old = closeStart($user, $plan);

    if ($secondLink === 'while Whish was unreachable') {
        $statuses[$old] = 'unreachable';
    }
    // Past the hour a link is reused, so a second one is made.
    $this->travel(61)->minutes();
    $new = closeStart($user->fresh(), $plan);
    expect($new)->not->toBe($old);

    [$first, $second] = $firstPaid === 'old first' ? [$old, $new] : [$new, $old];
    $statuses[$first] = 'success';
    $statuses[$second] = 'pending';
    closeRecheck();
    $statuses[$second] = 'success';
    closeRecheck();
    app(WhishCheckoutService::class)->handleSuccessCallback($second);
    closeRecheck();

    expect(endsAt($profile))->toBe('2027-01-15 12:00:00')
        ->and(App\Domains\Subscriptions\Models\Payment::query()->count())->toBe(1)
        ->and(closeIntent($second)->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and(closeIntent($second)->context['needs_review']['reason'])->toBe('payment_not_applied')
        ->and(noticesFor($admin))->toHaveCount(1)
        ->and(noticesFor($admin)->first()->message)->toContain($second);
    applyNow($admin, $second)->assertUnprocessable();
})->with(['replaced link' => 'replaced link', 'unreachable' => 'while Whish was unreachable'])
    ->with(['old first', 'new first']);
