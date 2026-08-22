<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Whish\DTOs\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\Contracts\IWhishCheckoutService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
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

    $result = app(IWhishCheckoutService::class)->startCheckout(new StartWhishCheckoutData(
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
            ],
        ], 200),
    ]);

    $updated = app(IWhishCheckoutService::class)->handleSuccessCallback($intent->external_id);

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
    $again = app(IWhishCheckoutService::class)->handleSuccessCallback($intent->external_id);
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

    $updated = app(IWhishCheckoutService::class)->handleFailureCallback($intent->external_id);

    expect($updated->status)->toBe(WhishPaymentIntentStatus::Pending)
        ->and(collect($updated->event_log)->pluck('type'))->toContain('callback.failure_received');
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

    expect(fn () => app(IWhishCheckoutService::class)->startCheckout(new StartWhishCheckoutData(
        purpose: WhishPaymentPurpose::AdminTest->value,
        amount: 1.0,
        currency: 'USD',
        invoice: 'Admin $1',
        initiatedByUserId: (int) $admin->id,
    )))->toThrow(\DomainException::class);

    $intent = WhishPaymentIntent::query()->latest('id')->first();

    expect($intent)->not->toBeNull()
        ->and($intent->status)->toBe(WhishPaymentIntentStatus::Error)
        ->and($intent->last_error)->toContain('400');
});
