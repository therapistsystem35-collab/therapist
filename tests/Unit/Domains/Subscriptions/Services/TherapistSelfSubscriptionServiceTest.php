<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('subscribes via demo payment and cancels prior active rows', function (): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(5),
        'max_patients' => 10,
        'max_storage' => 512,
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Self Subscribe Plan',
        'price' => 25.0,
        'max_patients' => 100,
        'max_storage_mb' => 2048,
        'is_active' => true,
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    $previous = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(3),
    );

    $subscription = app(TherapistSelfSubscriptionService::class)->subscribeViaDemoPayment(
        new SubscribeTherapistPlanData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $user->id,
            planId: (int) $plan->id,
            durationMonths: 3,
        ),
    );

    $profile->refresh();
    $previous->refresh();

    $payment = Payment::query()->where('subscription_id', $subscription->id)->first();

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and((int) $subscription->plan_id)->toBe((int) $plan->id)
        ->and($subscription->duration)->toBe(3)
        ->and((float) $subscription->total_price)->toBe(75.0)
        ->and($previous->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($previous->cancelled_at)->not->toBeNull()
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->max_patients)->toBe(100)
        ->and($profile->max_storage)->toBe(2048)
        ->and($payment)->not->toBeNull()
        ->and($payment?->payment_provider)->toBe(DemoSubscriptionPaymentGateway::PROVIDER)
        ->and($payment?->status)->toBe(PaymentStatus::Paid)
        ->and($payment?->paid_at)->not->toBeNull()
        ->and($payment?->failed_at)->toBeNull()
        ->and($payment?->invoice_number)->toBe(sprintf('INV-%s-%06d', now()->format('Y'), (int) $subscription->id))
        ->and($payment?->notes)->toContain('Demo payment')
        ->and($payment?->provider_response)->toBeArray()
        ->and($payment?->provider_response['plan_name'] ?? null)->toBe('Self Subscribe Plan')
        ->and($payment?->provider_response['card']['brand'] ?? null)->toBe('visa');

    Carbon::setTestNow();
});
