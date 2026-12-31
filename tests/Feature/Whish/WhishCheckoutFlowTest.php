<?php

declare(strict_types=1);

use App\Core\Audit\Models\SystemError;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.whish.enabled' => true,
        'services.whish.base_url' => 'https://whish.test/itel-service/api',
        'services.whish.channel' => 'test-channel',
        'services.whish.secret' => 'test-secret',
        'services.whish.website_url' => 'https://theralink.cloud/home',
        'services.whish.currency' => 'USD',
        'services.whish.user_agent' => 'TheraLinkTest/1.0',
        'services.whish.public_base_url' => 'https://tunnel.example',
        'app.url' => 'https://tunnel.example',
    ]);
});

it('starts an admin test checkout and stores collect url', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectUrl' => 'https://whish.money/pay/admin1'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();

    $result = app(WhishCheckoutService::class)->startCheckout(new StartWhishCheckoutData(
        purpose: WhishPaymentPurpose::AdminTest->value,
        amount: 1.0,
        currency: 'USD',
        invoice: 'Admin $1',
        initiatedByUserId: (int) $admin->id,
    ));

    expect($result->collectUrl)->toBe('https://whish.money/pay/admin1')
        ->and($result->intent->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and($result->intent->last_error)->toBeNull();
});

it('fulfills a subscription intent after success callback', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => 10,
        'max_storage' => 512,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'price' => 15.0,
        'max_patients' => 150,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $intent = WhishPaymentIntent::query()->create([
        'external_id' => 'tl_sub_success_1',
        'purpose' => WhishPaymentPurpose::Subscription,
        'amount' => 15.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'collect_url' => 'https://whish.money/pay/x',
        'initiated_by_user_id' => $user->id,
        'context' => [
            'therapist_profile_id' => (int) $profile->id,
            'therapist_user_id' => (int) $user->id,
            'plan_id' => (int) $plan->id,
            'duration_months' => 1,
        ],
        'event_log' => [],
    ]);

    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => [
                'collectStatus' => 'success',
                'payerPhoneNumber' => '96170123456',
                'amount' => 15.0,
                'currency' => 'USD',
            ],
        ], 200),
    ]);

    $updated = app(WhishCheckoutService::class)->handleSuccessCallback($intent->external_id);

    expect($updated->status)->toBe(WhishPaymentIntentStatus::Success)
        ->and($updated->subscription_id)->not->toBeNull()
        ->and($updated->payment_id)->not->toBeNull()
        ->and($updated->payer_phone)->toBe('96170123456');

    $subscription = Subscription::query()->findOrFail((int) $updated->subscription_id);
    $payment = Payment::query()->findOrFail((int) $updated->payment_id);

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->payment_provider)->toBe('whish')
        ->and($payment->transaction_id)->toBe('tl_sub_success_1')
        ->and($profile->fresh()->max_patients)->toBe(150);

    // Idempotent second callback
    $again = app(WhishCheckoutService::class)->handleSuccessCallback($intent->external_id);
    expect($again->subscription_id)->toBe($updated->subscription_id)
        ->and(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(1);
});

it('keeps intent pending after failure callback when still payable', function (): void {
    $admin = User::factory()->admin()->create();

    $intent = WhishPaymentIntent::query()->create([
        'external_id' => 'tl_fail_pending',
        'purpose' => WhishPaymentPurpose::AdminTest,
        'amount' => 1.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'collect_url' => 'https://whish.money/pay/y',
        'initiated_by_user_id' => $admin->id,
        'context' => [],
        'event_log' => [],
    ]);

    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectStatus' => 'pending'],
        ], 200),
    ]);

    $updated = app(WhishCheckoutService::class)->handleFailureCallback($intent->external_id);

    expect($updated->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and(collect($updated->event_log)->pluck('type'))->toContain('callback.failure_received');
});

it('reports a failure callback whose status check throws to system errors and keeps it on the intent', function (): void {
    Cache::flush();
    $admin = User::factory()->admin()->create();

    $intent = WhishPaymentIntent::query()->create([
        'external_id' => 'tl_fail_throws',
        'purpose' => WhishPaymentPurpose::AdminTest,
        'amount' => 1.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'collect_url' => 'https://whish.money/pay/z',
        'initiated_by_user_id' => $admin->id,
        'context' => [],
        'event_log' => [],
    ]);

    // Whish switched off after checkout: the status check throws instead of answering.
    config(['services.whish.enabled' => false]);

    $updated = app(WhishCheckoutService::class)->handleFailureCallback($intent->external_id);

    expect($updated->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and($updated->last_error)->toBe('Whish Pay is not configured. Set WHISH_ENABLED and credentials.')
        ->and(collect($updated->event_log)->pluck('type'))->toContain('callback.failure_exception')
        ->and(SystemError::query()->sole()->message_stack_trace)
        ->toStartWith('[whish.callback.failure_status_check_failed]')
        ->toContain('Whish Pay is not configured');
});

it('records create payment errors on the intent', function (): void {
    Http::fake([
        'https://whish.test/itel-service/api/payment/whish' => Http::response([
            'status' => false,
            'code' => '400',
            'dialog' => ['message' => 'Bad request'],
        ], 200),
    ]);

    $admin = User::factory()->admin()->create();

    expect(fn () => app(WhishCheckoutService::class)->startCheckout(new StartWhishCheckoutData(
        purpose: WhishPaymentPurpose::AdminTest->value,
        amount: 1.0,
        currency: 'USD',
        invoice: 'Admin $1',
        initiatedByUserId: (int) $admin->id,
    )))->toThrow(DomainException::class);

    $intent = WhishPaymentIntent::query()->latest('id')->first();

    expect($intent)->not->toBeNull()
        ->and($intent->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($intent->last_error)->toContain('400');
});

it('adds a paid Whish period to the end date for the same plan and restarts for another', function (bool $samePlan, string $expectedEndsAt): void {
    $this->travelTo('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => '2026-07-09 12:00:00',
    ]);
    $plan = SubscriptionPlan::factory()->create(['price' => 15.0, 'is_active' => true, 'has_1_month' => true]);
    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $samePlan ? $plan->id : SubscriptionPlan::factory()->create()->id,
    ]);

    $intent = WhishPaymentIntent::query()->create([
        'external_id' => 'tl_sub_extend',
        'purpose' => WhishPaymentPurpose::Subscription,
        'amount' => 15.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'collect_url' => 'https://whish.money/pay/x',
        'initiated_by_user_id' => $user->id,
        'context' => [
            'therapist_profile_id' => (int) $profile->id,
            'therapist_user_id' => (int) $user->id,
            'plan_id' => (int) $plan->id,
            'duration_months' => 1,
        ],
        'event_log' => [],
    ]);

    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectStatus' => 'success', 'payerPhoneNumber' => '96170123456', 'amount' => 15.0, 'currency' => 'USD'],
        ], 200),
    ]);

    app(WhishCheckoutService::class)->handleSuccessCallback($intent->external_id);
    app(WhishCheckoutService::class)->handleSuccessCallback($intent->external_id);

    expect($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt);
})->with([
    'same plan' => [true, '2026-08-08 12:00:00'],
    'different plan' => [false, '2026-08-03 12:00:00'],
]);

it('keeps only the newest entries of an intent event log', function (): void {
    $intent = WhishPaymentIntent::query()->create([
        'external_id' => 'tl_log_cap_1',
        'purpose' => WhishPaymentPurpose::AdminTest,
        'amount' => 1.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'event_log' => [],
    ]);

    foreach (range(1, WhishPaymentIntent::EVENT_LOG_MAX + 5) as $n) {
        $intent->appendEvent('test.event', ['n' => $n]);
    }

    $log = $intent->fresh()->event_log;
    expect($log)->toHaveCount(WhishPaymentIntent::EVENT_LOG_MAX)
        ->and($log[0]['payload']['n'])->toBe(6)
        ->and(end($log)['payload']['n'])->toBe(WhishPaymentIntent::EVENT_LOG_MAX + 5);
});

it('asks Whish about one payment at most six times a minute from public callbacks', function (): void {
    WhishPaymentIntent::query()->create([
        'external_id' => 'tl_cb_limit_1',
        'purpose' => WhishPaymentPurpose::AdminTest,
        'amount' => 1.0,
        'currency' => 'USD',
        'status' => WhishPaymentIntentStatus::Pending,
        'event_log' => [],
    ]);

    Http::fake([
        'https://whish.test/itel-service/api/payment/collect/status' => Http::response([
            'status' => true,
            'code' => null,
            'data' => ['collectStatus' => 'pending'],
        ], 200),
    ]);

    foreach (range(1, 8) as $ignored) {
        $this->get('/whish/callback/success?externalId=tl_cb_limit_1')->assertOk();
    }

    Http::assertSentCount(6);
});
