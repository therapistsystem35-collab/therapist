<?php

declare(strict_types=1);

use App\Console\Commands\CheckSubscriptionExpiryCommand;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Users\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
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

// ─── Rule 6: no free checkout in production ─────────────────────────────────

it('reports the checkout mode', function (bool $whish, string $env, string $mode): void {
    config(['services.whish.enabled' => $whish]);
    $this->app['env'] = $env;
    [$user] = payingTherapist();

    $this->actingAs($user)->getJson('/api/physio/subscription')->assertOk()->assertJsonPath('data.checkout_mode', $mode);
})->with([
    [true, 'production', 'whish'],
    [true, 'testing', 'whish'],
    [false, 'testing', 'demo'],
    [false, 'production', 'contact'],
]);

it('refuses the demo checkout in production and records nothing', function (?string $locale, string $message): void {
    config(['services.whish.enabled' => false]);
    $this->app['env'] = 'production';
    [$user, $profile, $plan] = payingTherapist();
    if ($locale !== null) {
        $this->withCredentials()->withCookie('tl_locale', $locale)->withHeader('Referer', config('app.url'));
    }

    checkout($user, $plan)->assertUnprocessable()->assertJsonPath('errors.subscription.0', $message);

    expect(Subscription::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(0)
        ->and(endsAt($profile))->toBe('2026-07-09 12:00:00');
})->with([
    'en' => [null, 'Online payment is not available right now. Please contact us to renew or change your plan.'],
    'ar' => ['ar', 'الدفع الإلكتروني غير متاح حالياً. يرجى التواصل معنا لتجديد خطتك أو تغييرها.'],
]);

it('keeps admin plan assignment working in production without Whish', function (): void {
    config(['services.whish.enabled' => false]);
    $this->app['env'] = 'production';
    [$user, , $plan] = payingTherapist();
    $this->actingAs(User::factory()->admin()->create());

    app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $user->therapistProfile->id,
        therapistUserId: (int) $user->id,
        planId: (int) $plan->id,
        durationMonths: 1,
    ));

    expect(Payment::query()->count())->toBe(1);
});

// ─── Rule 7: one open payment per therapist ─────────────────────────────────

it('returns the same link for the same purchase within the hour', function (): void {
    fakeWhish();
    [$user, , $plan] = payingTherapist();

    checkout($user, $plan)->assertOk()->assertJsonPath('data.redirect', 'https://whish.money/pay/1');
    $this->travelTo('2026-07-04 12:59:00');
    checkout($user, $plan)->assertOk()->assertJsonPath('data.redirect', 'https://whish.money/pay/1');

    expect(WhishPaymentIntent::query()->count())->toBe(1);
});

it('refuses a different purchase while a payment is in progress and offers its link', function (): void {
    fakeWhish();
    [$user, , $plan] = payingTherapist();

    checkout($user, $plan)->assertOk();

    checkout($user, $plan, 12)
        ->assertUnprocessable()
        ->assertJsonPath('errors.subscription.0', 'You have a payment in progress. Continue that payment, or try again in an hour.')
        ->assertJsonPath('data.payment_in_progress.collect_url', 'https://whish.money/pay/1');

    expect(WhishPaymentIntent::query()->count())->toBe(1);
});

it('supersedes a link older than an hour and makes a new one', function (): void {
    fakeWhish();
    [$user, , $plan] = payingTherapist();

    checkout($user, $plan)->assertOk();
    $this->travelTo('2026-07-04 13:01:00');
    checkout($user, $plan)->assertOk()->assertJsonPath('data.redirect', 'https://whish.money/pay/2');

    $old = WhishPaymentIntent::query()->orderBy('id')->firstOrFail();

    expect($old->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and($old->context['superseded_at'])->not->toBeNull()
        ->and(collect($old->event_log)->pluck('type'))->toContain('checkout.superseded');
});

it('confirms a paid open link instead of creating another', function (): void {
    $statuses = [];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist();

    checkout($user, $plan)->assertOk();
    $statuses[WhishPaymentIntent::query()->firstOrFail()->external_id] = 'success';

    checkout($user, $plan)
        ->assertUnprocessable()
        ->assertJsonPath('errors.subscription.0', 'Your previous payment was just confirmed and your plan is updated. No new payment was started.');

    expect(WhishPaymentIntent::query()->count())->toBe(1)
        ->and(endsAt($profile))->toBe('2026-08-08 12:00:00');
});

it('refuses a second checkout while one is being prepared', function (): void {
    fakeWhish();
    [$user, , $plan] = payingTherapist();
    Cache::lock('whish-subscription-checkout:'.$user->id, 120)->get();

    checkout($user, $plan)
        ->assertUnprocessable()
        ->assertJsonPath('errors.subscription.0', 'A checkout is already being prepared. Please wait a moment and try again.');

    expect(WhishPaymentIntent::query()->count())->toBe(0);
});

it('does not apply a second payment for the same period', function (): void {
    $statuses = ['tl_a' => 'success', 'tl_b' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist(locale: 'ar');
    $other = payablePlan(40.0);
    pendingIntent($user, $plan, 'tl_a');
    pendingIntent($user, $other, 'tl_b');
    $this->travelTo('2026-07-04 12:10:00');
    $service = app(WhishCheckoutService::class);

    $service->handleSuccessCallback('tl_a');
    $second = $service->handleSuccessCallback('tl_b');
    $service->handleSuccessCallback('tl_b');

    expect($second->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($second->subscription_id)->toBeNull()
        ->and($second->last_error)->toContain('tl_a')
        ->and(Subscription::query()->where('therapist_id', $user->id)->latest('id')->value('plan_id'))->toBe($plan->id)
        ->and(Payment::query()->count())->toBe(1)
        ->and(endsAt($profile))->toBe('2026-08-08 12:00:00')
        ->and(noticesFor($user)->pluck('title')->all())->toBe(['تم تأكيد الدفع', 'تم استلام الدفعة ولم تُطبَّق']);
});

it('applies a purchase started after the previous one was fulfilled', function (): void {
    $statuses = ['tl_a' => 'success', 'tl_b' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist();
    pendingIntent($user, $plan, 'tl_a');
    app(WhishCheckoutService::class)->handleSuccessCallback('tl_a');

    $this->travelTo('2026-07-04 12:10:00');
    pendingIntent($user, $plan, 'tl_b');
    app(WhishCheckoutService::class)->handleSuccessCallback('tl_b');

    expect(endsAt($profile))->toBe('2026-09-07 12:00:00');
});

it('tells the therapist once when activation fails after payment', function (): void {
    $statuses = ['tl_a' => 'success'];
    fakeWhish($statuses);
    [$user, $profile, $plan] = payingTherapist();
    pendingIntent($user, $plan, 'tl_a');
    $plan->update(['is_active' => false]);
    $service = app(WhishCheckoutService::class);

    foreach (range(1, 2) as $attempt) {
        expect(fn () => $service->handleSuccessCallback('tl_a'))->toThrow(DomainException::class);
    }

    expect(noticesFor($user)->pluck('message')->all())->toBe([
        'We received your payment (reference tl_a), but your plan could not be activated. Please contact us.',
    ])->and(endsAt($profile))->toBe('2026-07-09 12:00:00');
});

it('re-checks pending payments on a schedule, superseded ones included', function (): void {
    $statuses = ['tl_down' => 'unreachable', 'tl_broken' => 'success', 'tl_paid' => 'success', 'tl_old' => 'success'];
    fakeWhish($statuses);
    [$old, , $oldPlan] = payingTherapist();
    $this->travelTo('2026-06-26 12:00:00');
    pendingIntent($old, $oldPlan, 'tl_old');
    $this->travelTo('2026-07-04 12:00:00');

    [$down, , $downPlan] = payingTherapist();
    pendingIntent($down, $downPlan, 'tl_down');
    [$broken, , $brokenPlan] = payingTherapist();
    pendingIntent($broken, $brokenPlan, 'tl_broken');
    $brokenPlan->update(['is_active' => false]);
    [$paid, $paidProfile, $paidPlan] = payingTherapist();
    $intent = pendingIntent($paid, $paidPlan, 'tl_paid');
    $intent->forceFill(['context' => [...$intent->context, 'superseded_at' => now()->toIso8601String()]])->save();

    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();

    expect(WhishPaymentIntent::query()->orderBy('id')->pluck('status', 'external_id')->map->value->all())->toBe([
        'tl_old' => 'success',
        'tl_down' => 'pending',
        'tl_broken' => 'error',
        'tl_paid' => 'success',
    ])->and(endsAt($paidProfile))->toBe('2026-08-08 12:00:00');
});

it('does not grow the event log when a re-check finds nothing new', function (): void {
    fakeWhish();
    [$user, , $plan] = payingTherapist();
    pendingIntent($user, $plan, 'tl_wait');

    $this->artisan('theralink:reconcile-whish-payments')->assertSuccessful();

    expect(WhishPaymentIntent::query()->firstOrFail()->event_log)->toBe([]);
});

it('schedules the payment re-check every ten minutes without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'theralink:reconcile-whish-payments'));

    expect($event?->expression)->toBe('*/10 * * * *')
        ->and($event?->withoutOverlapping)->toBeTrue();
});

// ─── Rule 8: return message, lock message, expiry notices ───────────────────

it('shows the Whish return message once after the page load', function (string $route, string $state, string $locale, string $type, string $message): void {
    [$user, , $plan] = payingTherapist();
    $intent = pendingIntent($user, $plan, 'tl_back');
    $intent->forceFill(['status' => WhishPaymentIntentStatus::from($state)])->save();
    $this->actingAs($user)->withCredentials()->withCookie('tl_locale', $locale)->withHeader('Referer', config('app.url'));

    $this->get("/whish/redirect/{$route}?externalId=tl_back")->assertRedirect('/physio-dashboard/subscription');
    $this->get('/physio-dashboard/subscription')->assertOk();

    $this->getJson('/api/physio/subscription')
        ->assertOk()
        ->assertJsonPath('data.whish_flash', ['type' => $type, 'message' => $message]);
    $this->getJson('/api/physio/subscription')->assertJsonPath('data.whish_flash', null);
})->with([
    'not yet fulfilled' => ['success', 'pending', 'en', 'success', 'Thank you. Your plan will activate once Whish confirms the payment (usually a few seconds). Refresh if it is not active yet.'],
    'fulfilled' => ['success', 'success', 'en', 'success', 'Payment confirmed. Your plan is active.'],
    'not applied' => ['success', 'error', 'en', 'error', 'We received your payment but your plan was not updated. Please contact us.'],
    'failed' => ['failure', 'pending', 'ar', 'error', 'لم تكتمل عملية الدفع. يمكنك المحاولة مرة أخرى من صفحة الاشتراك.'],
]);

it('gives a locked therapist the translated lock message instead of a bare 403', function (): void {
    [$user, , $plan] = payingTherapist('2026-08-20 12:00:00');

    checkout($user, $plan)
        ->assertUnprocessable()
        ->assertJsonPath('errors.subscription.0', 'Renewal opens on Aug 13, 2026 at 12:00 PM, 7 days before your current plan ends.');
});

it('writes the expiry notices in the recipient language', function (string $endsAt, ?string $locale, string $title, string $message): void {
    User::factory()->admin()->create();
    [$user] = payingTherapist($endsAt, $locale);

    $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    expect(noticesFor($user)->map->only(['title', 'message'])->all())->toBe([['title' => $title, 'message' => $message]]);
})->with([
    ['2026-07-09 12:00:00', null, 'Subscription Expiring in 5 Days', 'Your subscription expires in 5 days on 2026-07-09.'],
    ['2026-07-09 12:00:00', 'ar', 'ينتهي اشتراكك خلال 5 أيام', 'ينتهي اشتراكك خلال 5 أيام، في 2026-07-09.'],
    ['2026-07-05 12:00:00', 'ar', 'ينتهي اشتراكك غداً', 'ينتهي اشتراكك غداً (2026-07-05). جدّد الآن حتى لا تفقد إمكانية الوصول.'],
    ['2026-07-03 12:00:00', null, 'Subscription Expired', 'Your subscription expired on 2026-07-03. Renew now.'],
    ['2026-07-03 12:00:00', 'ar', 'انتهى الاشتراك', 'انتهى اشتراكك في 2026-07-03. جدّد الآن.'],
]);

it('sends the expiring soon notice once per end date, not every day', function (): void {
    $this->travelTo('2026-07-03 08:00:00');
    $admin = User::factory()->admin()->create();
    [$user, $profile] = payingTherapist('2026-07-10 12:00:00');
    $run = fn () => $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();
    $expiring = fn (User $to) => noticesFor($to)->where('type', 'subscription_expiry_7d')->count();

    $run();
    foreach (['2026-07-04', '2026-07-05', '2026-07-08'] as $day) {
        $this->travelTo("{$day} 08:00:00");
        $run();
    }

    expect($expiring($user))->toBe(1)->and($expiring($admin))->toBe(1);

    $profile->update(['subscription_ends_at' => '2026-08-09 12:00:00']);
    $this->travelTo('2026-08-02 08:00:00');
    $run();

    expect($expiring($user))->toBe(2)->and($expiring($admin))->toBe(2);
});

it('sends the expired notice once per end date, to the therapist and the admin', function (): void {
    $admin = User::factory()->admin()->create();
    [$user, $profile] = payingTherapist('2026-07-03 12:00:00');
    $run = fn () => $this->artisan(CheckSubscriptionExpiryCommand::class)->assertSuccessful();

    $run();
    Notification::query()->delete(); // a cleared inbox does not bring the notice back
    $this->travelTo('2026-07-05 08:00:00');
    $run();

    expect(Notification::query()->count())->toBe(0);

    $profile->update(['subscription_ends_at' => '2026-08-04 12:00:00']);
    $this->travelTo('2026-08-05 08:00:00');
    $run();
    $this->travelTo('2026-08-06 08:00:00');
    $run();

    expect(noticesFor($user)->pluck('message')->all())->toBe(['Your subscription expired on 2026-08-04. Renew now.'])
        ->and(noticesFor($admin))->toHaveCount(1);
});
