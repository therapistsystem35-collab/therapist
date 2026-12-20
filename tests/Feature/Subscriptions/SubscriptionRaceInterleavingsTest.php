<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Services\SubscriptionMoneyCheck;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/subscription-payment-helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config([
        'services.whish.enabled' => true, 'services.whish.base_url' => 'https://whish.test/api',
        'services.whish.channel' => 'test-channel', 'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
    ]);
    $this->travelTo('2026-12-13 12:00:00');
});

afterEach(function (): void {
    expect(array_filter(app(SubscriptionMoneyCheck::class)->violations()))->toBe([]);
});

it('survives 20 repeated double-click renewal interleavings with one intent each', function (): void {
    $statuses = [];
    fakeWhish($statuses);

    for ($round = 0; $round < 20; $round++) {
        [$user, , $plan] = payingTherapist();
        $first = checkout($user, $plan)->assertOk();
        $second = checkout($user->fresh(), $plan)->assertOk();
        $intents = App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent::query()
            ->where('initiated_by_user_id', $user->id)->get();

        expect($intents)->toHaveCount(1)
            ->and($first->json('data.external_id'))->toBe($second->json('data.external_id'));
    }
});

it('survives 20 two-tab checkout interleavings without duplicate payment intents', function (): void {
    $statuses = [];
    fakeWhish($statuses);

    for ($round = 0; $round < 20; $round++) {
        [$user, , $plan] = payingTherapist();
        // Each tab posts the same terms from its own page state before either tab refreshes.
        $tabA = checkout($user, $plan)->assertOk();
        $tabB = checkout($user->fresh(), $plan)->assertOk();
        expect($tabA->json('data.external_id'))->toBe($tabB->json('data.external_id'))
            ->and(App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent::query()->where('initiated_by_user_id', $user->id)->count())->toBe(1);
    }
});

it('survives 20 callback and scheduled re-check interleavings with one payment and one extension', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    $checkout = app(WhishCheckoutService::class);

    for ($round = 0; $round < 20; $round++) {
        [$user, $profile, $plan] = payingTherapist();
        $reference = 'tl_race_callback_'.$round;
        $intent = pendingIntent($user, $plan, $reference);
        $statuses[$reference] = 'success';
        $checkout->handleSuccessCallback($reference);
        $checkout->recheckPendingSubscriptions();
        $checkout->handleSuccessCallback($reference);

        expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Success)
            ->and(App\Domains\Subscriptions\Models\Payment::query()->where('transaction_id', $reference)->count())->toBe(1)
            ->and(App\Domains\Subscriptions\History\EndDateChange::query()->where('whish_payment_intent_id', $intent->id)->count())->toBe(1)
            ->and($profile->refresh()->subscription_ends_at->toDateTimeString())->toBe('2027-01-12 12:00:00');
    }
});

it('survives 20 payment and admin-plan assignment interleavings without overwriting the admin plan', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    $admin = User::factory()->admin()->create();
    $assignment = app(TherapistSubscriptionAssignmentService::class);
    $checkout = app(WhishCheckoutService::class);

    for ($round = 0; $round < 20; $round++) {
        [$user, $profile, $plan] = payingTherapist();
        $intent = pendingIntent($user, $plan, 'tl_race_admin_plan_'.$round);
        $otherPlan = payablePlan(60);
        $assignment->assignPlan(new AssignPlanSubscriptionData((int) $profile->id, (int) $user->id, (int) $otherPlan->id, 1));
        $statuses[$intent->external_id] = 'success';
        $checkout->recheckPendingSubscriptions();

        expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Error)
            ->and($profile->refresh()->subscription_ends_at->toDateTimeString())->toBe('2027-01-12 12:00:00')
            ->and(App\Domains\Subscriptions\Models\Subscription::query()->where('therapist_id', $user->id)->where('status', 'active')->value('plan_id'))->toBe($otherPlan->id)
            ->and(App\Domains\Subscriptions\History\EndDateChange::query()->where('therapist_user_id', $user->id)->latest('id')->value('reason'))->toBe('admin_plan');
    }
});

it('survives 20 payment and admin-days interleavings without dropping either grant', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    $admin = User::factory()->admin()->create();
    $assignment = app(TherapistSubscriptionAssignmentService::class);
    $checkout = app(WhishCheckoutService::class);

    for ($round = 0; $round < 20; $round++) {
        [$user, $profile, $plan] = payingTherapist();
        $intent = pendingIntent($user, $plan, 'tl_race_admin_days_'.$round);
        $assignment->assignManualDays(new AssignManualDaysSubscriptionData((int) $profile->id, (int) $user->id, 5, 'Race test gift'));
        $statuses[$intent->external_id] = 'success';
        $checkout->recheckPendingSubscriptions();

        expect($intent->refresh()->status)->toBe(WhishPaymentIntentStatus::Success)
            ->and($profile->refresh()->subscription_ends_at->toDateTimeString())->toBe('2027-01-17 12:00:00')
            ->and(App\Domains\Subscriptions\Models\Payment::query()->where('transaction_id', $intent->external_id)->count())->toBe(1);
    }
});
