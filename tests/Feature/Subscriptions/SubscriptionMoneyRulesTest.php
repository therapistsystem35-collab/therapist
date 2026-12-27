<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\History\EndDateChange;
use App\Domains\Subscriptions\History\EndDateChangeReason;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\PaymentRepository;
use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Subscriptions\Whish\Services\WhishSubscriptionFulfillmentService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
    ]);
    $this->travelTo('2026-07-04 12:00:00');
});

function moneyViolations(): array
{
    return array_filter(app(SubscriptionMoneyCheck::class)->violations());
}

/** @return array{0: User, 1: TherapistProfile, 2: SubscriptionPlan} */
function adminMadeTherapist(): array
{
    return EndDateChangeReason::because(EndDateChangeReason::ADMIN_NEW_THERAPIST, fn (): array => payingTherapist());
}

function recheck(): void
{
    app(WhishCheckoutService::class)->recheckPendingSubscriptions();
}

it('writes one history row for a confirmed payment, however often it is re-checked', function (): void {
    $statuses = ['tl_a' => 'success'];
    fakeWhish($statuses);
    [$user, , $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_a');

    recheck();
    recheck();
    app(WhishCheckoutService::class)->handleSuccessCallback('tl_a');

    $rows = EndDateChange::query()->where('therapist_user_id', $user->id)->where('reason', 'whish_payment')->get();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->old_ends_at->toDateTimeString())->toBe('2026-07-09 12:00:00')
        ->and($rows[0]->new_ends_at->toDateTimeString())->toBe('2026-08-08 12:00:00')
        ->and((int) $rows[0]->whish_payment_intent_id)->toBe((int) $intent->id)
        ->and($rows[0]->payment_id)->not->toBeNull()
        ->and(moneyViolations())->toBe([]);
});

it('rejects a second end-date history row for the same payment (money rule 3)', function (): void {
    $statuses = ['tl_rule_three' => 'success'];
    fakeWhish($statuses);
    [$user, , $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_rule_three');

    recheck();

    $original = EndDateChange::query()->where('whish_payment_intent_id', $intent->id)->firstOrFail();
    $duplicate = $original->getAttributes();
    unset($duplicate['id']);

    expect(fn () => DB::table('subscription_end_date_changes')->insert($duplicate))
        ->toThrow(QueryException::class);
});

it('raises a refund task for every admin when paid money cannot be applied', function (): void {
    $statuses = ['tl_off' => 'success'];
    fakeWhish($statuses);
    $admin = User::factory()->admin()->create(['is_active' => true]);
    [$user, $profile, $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_off');
    $plan->forceFill(['is_active' => false])->save();

    recheck();
    recheck();

    $alerts = noticesFor($admin);

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and(endsAt($profile))->toBe('2026-07-09 12:00:00')
        ->and($alerts)->toHaveCount(1)
        ->and($alerts[0]->message)->toContain('tl_off')
        ->and(noticesFor($user))->toHaveCount(1)
        ->and(moneyViolations())->toBe([]);
});

it('retries activation after a temporary failure and saves nothing half done', function (): void {
    $statuses = ['tl_retry' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_retry');
    $payments = Payment::query()->count();

    $fail = true;
    Payment::creating(function () use (&$fail): void {
        if ($fail) {
            throw new RuntimeException('database went away');
        }
    });

    recheck();

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and(endsAt($profile))->toBe('2026-07-09 12:00:00')
        ->and(Payment::query()->count())->toBe($payments)
        ->and(moneyViolations())->toBe([]);

    $fail = false;
    $this->travel(30)->days();
    recheck();

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(EndDateChange::query()->where('reason', 'whish_payment')->count())->toBe(1);
});

it('does not activate when Whish reports another amount or currency', function (array $reported): void {
    Http::fake(['*' => Http::response(['status' => true, 'code' => null, 'data' => ['collectStatus' => 'success', ...$reported]])]);
    [$user, $profile, $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_amount');

    recheck();

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($intent->last_error)->toContain('expected')
        ->and(endsAt($profile))->toBe('2026-07-09 12:00:00')
        ->and(moneyViolations())->toBe([]);
})->with([
    'wrong amount' => [['amount' => 1]],
    'wrong currency' => [['currency' => 'LBP']],
]);

it('reports an end date moved outside a payment or admin action', function (): void {
    [$user, $profile] = adminMadeTherapist();

    $profile->forceFill(['subscription_ends_at' => '2027-01-01 00:00:00'])->save();

    expect(moneyViolations())->toHaveKey(1);
});

it('flags confirmed money that has neither days nor an admin review task', function (): void {
    [$user, , $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_rule_two');
    $intent->forceFill(['context' => [...$intent->context, 'paid_confirmed_at' => now()->toIso8601String()]])->save();
    $intent->forceFill(['status' => WhishPaymentIntentStatus::Error])->save();

    expect(moneyViolations())->toHaveKey(2);
});

it('reports an end date moved without a history row', function (): void {
    [$user] = adminMadeTherapist();

    DB::table('therapist_profiles')->where('user_id', $user->id)->update(['subscription_ends_at' => '2027-01-01 00:00:00']);

    expect(moneyViolations())->toHaveKey(6);
});

it('flags paid ledger rows whose amount or currency no longer matches the confirmed intent', function (): void {
    [$user, , $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_rule_four');
    $payment = Payment::factory()->create([
        'subscription_id' => Subscription::query()->where('therapist_id', $user->id)->latest('id')->value('id'),
        'amount' => $intent->amount, 'currency' => 'LBP', 'payment_provider' => 'whish', 'status' => 'paid',
    ]);
    $intent->forceFill(['status' => WhishPaymentIntentStatus::Success, 'payment_id' => $payment->id, 'context' => [...$intent->context, 'amount_verified' => true]])->save();
    DB::table('payments')->where('id', $payment->id)->update(['currency' => 'LBP']);
    $payment->refresh();
    DB::table('whish_payment_intents')->where('id', $intent->id)->update(['currency' => 'USD']);

    expect(moneyViolations())->toHaveKey(4);
});

it('flags a non-admin end date moving backwards', function (): void {
    [$user, $profile] = adminMadeTherapist();
    EndDateChangeReason::because(EndDateChangeReason::UNSPECIFIED, fn () => $profile->update([
        'subscription_ends_at' => $profile->subscription_ends_at->copy()->subDay(),
    ]));

    expect(moneyViolations())->toHaveKey(5);
});

it('records an admin plan assignment as free and keeps it out of revenue', function (): void {
    [$user, $profile, $plan] = adminMadeTherapist();

    app(TherapistSubscriptionAssignmentService::class)->assignPlan(
        new AssignPlanSubscriptionData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $user->id,
            planId: (int) $plan->id,
            durationMonths: 1,
        ),
    );

    $month = app(PaymentRepository::class)->sumPaidRevenueForCalendarMonth(2026, 7);

    expect((float) Payment::query()->latest('id')->value('amount'))->toBe(0.0)
        ->and($month)->toBe(0.0)
        ->and(EndDateChange::query()->latest('id')->value('reason'))->toBe('admin_plan')
        ->and(moneyViolations())->not->toHaveKey(7);
});

it('flags a paid ledger row that is no longer included in confirmed revenue', function (): void {
    $statuses = ['tl_rule_seven' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_rule_seven');
    recheck();
    Payment::query()->where('transaction_id', 'tl_rule_seven')->update(['status' => 'failed']);

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(moneyViolations())->toHaveKey(7);
});

it('applies one payment once even when a second process holds a stale copy of it', function (): void {
    [$user, $profile, $plan] = adminMadeTherapist();
    $intent = pendingIntent($user, $plan, 'tl_stale');
    $intent->forceFill(['context' => [...$intent->context, 'amount_verified' => true, 'paid_confirmed_at' => now()->toIso8601String()]])->save();
    $stale = $intent->fresh();
    $fulfil = app(WhishSubscriptionFulfillmentService::class);

    $fulfil->fulfillSubscriptionIntent($intent);
    $fulfil->fulfillSubscriptionIntent($stale);

    expect(endsAt($profile))->toBe('2026-08-08 12:00:00')
        ->and(Payment::query()->where('transaction_id', 'tl_stale')->count())->toBe(1)
        ->and(moneyViolations())->toBe([]);
});

it('runs the money checker over a populated isolated database', function (): void {
    [$user, $profile, $plan] = adminMadeTherapist();
    $statuses = ['tl_populated_check' => 'success'];
    fakeWhish($statuses);
    $intent = pendingIntent($user, $plan, 'tl_populated_check');
    recheck();

    expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and(Payment::query()->where('transaction_id', 'tl_populated_check')->exists())->toBeTrue()
        ->and(EndDateChange::query()->where('therapist_user_id', $user->id)->exists())->toBeTrue();

    $this->artisan('theralink:check-subscription-money')->assertSuccessful();
});
