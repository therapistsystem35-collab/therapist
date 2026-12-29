<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

function selfSubscribeData(TherapistProfile $profile, SubscriptionPlan $plan, int $durationMonths = 1): SubscribeTherapistPlanData
{
    return new SubscribeTherapistPlanData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        planId: (int) $plan->id,
        durationMonths: $durationMonths,
    );
}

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
        'has_12_month' => true,
    ]);

    $previous = Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
    ]);

    // Same plan as the previous one: the new period is added to the 5 days left.
    $expectedEndsAt = now()->addDays(5 + SubscriptionDurationCalculator::daysFromMonths(12));

    $result = app(TherapistSelfSubscriptionService::class)->subscribe(
        new SubscribeTherapistPlanData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $user->id,
            planId: (int) $plan->id,
            durationMonths: 12,
        ),
    );

    $subscription = $result->subscription;

    expect($result->redirectToWhish)->toBeFalse()
        ->and($subscription)->not->toBeNull();

    $profile->refresh();
    $previous->refresh();

    $payment = Payment::query()->where('subscription_id', $subscription->id)->first();

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and((int) $subscription->plan_id)->toBe((int) $plan->id)
        ->and($subscription->duration)->toBe(12)
        ->and((float) $subscription->total_price)->toBe(300.0)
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

it('rejects self-subscribe for admin-only free trial plans', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $service = app(TherapistSelfSubscriptionService::class);

    expect(fn () => $service->subscribeViaDemoPayment(selfSubscribeData($profile, $plan)))
        ->toThrow(DomainException::class, 'Selected plan is not available for self-service checkout.');
});

it('rejects self-subscribe when patient count exceeds plan max_patients', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 2,
        'max_storage_mb' => 10240,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $user->id,
    ]);

    $service = app(TherapistSelfSubscriptionService::class);

    expect(fn () => $service->subscribe(selfSubscribeData($profile, $plan)))
        ->toThrow(DomainException::class, 'This plan allows up to 2 patients, but you already have 3.');

    expect(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0);
});

it('allows self-subscribe when plan alone is below usage but extras cover it and persists plan plus extras', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => 10,
        'max_storage' => 512,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 5,
        'max_storage_mb' => 2048,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $user->id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 3,
    ]);

    Patient::factory()->count(7)->create([
        'therapist_id' => $user->id,
    ]);

    $result = app(TherapistSelfSubscriptionService::class)->subscribe(selfSubscribeData($profile, $plan));

    expect($result->subscription)->not->toBeNull()
        ->and($profile->fresh()->max_patients)->toBe(8);
});

it('rejects self-subscribe when storage usage exceeds plan max_storage_mb', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 100,
        'max_storage_mb' => 10,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.pdf',
        'file_size' => 11 * 1024 * 1024,
        'file_path' => 'patients/1/large.pdf',
    ]);

    $service = app(TherapistSelfSubscriptionService::class);

    expect(fn () => $service->subscribe(selfSubscribeData($profile, $plan)))
        ->toThrow(DomainException::class, 'This plan allows 10 MB of storage, but you already use 11 MB.');

    expect(Subscription::query()->where('therapist_id', $user->id)->count())->toBe(0);
});

it('allows self-subscribe when usage equals plan limits', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 2,
        'max_storage_mb' => 10,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $user->id,
    ]);

    FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'exact.pdf',
        'file_size' => 10 * 1024 * 1024,
        'file_path' => 'patients/1/exact.pdf',
    ]);

    $result = app(TherapistSelfSubscriptionService::class)->subscribe(
        selfSubscribeData($profile, $plan),
    );

    $subscription = $result->subscription;

    expect($result->redirectToWhish)->toBeFalse()
        ->and($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($profile->fresh()->max_patients)->toBe(2)
        ->and($profile->fresh()->max_storage)->toBe(10);
});

it('rejects self-subscribe when profile limits are unlimited but plan caps are below usage', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => -1,
        'max_storage' => -1,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 2,
        'max_storage_mb' => 10,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $user->id,
    ]);

    $service = app(TherapistSelfSubscriptionService::class);

    expect(fn () => $service->subscribe(selfSubscribeData($profile, $plan)))
        ->toThrow(DomainException::class, 'you already have 3');
});

it('allows self-subscribe with unlimited plan limits and writes -1 to profile', function (): void {
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'max_patients' => 10,
        'max_storage' => 512,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'price' => 25.0,
        'max_patients' => 100,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => true,
    ]);
    $plan->forceFill([
        'max_patients' => -1,
        'max_storage_mb' => -1,
    ])->saveQuietly();

    Patient::factory()->count(5)->create([
        'therapist_id' => $user->id,
    ]);

    app(TherapistSelfSubscriptionService::class)->subscribe(
        selfSubscribeData($profile, $plan),
    );

    $profile->refresh();

    expect($profile->max_patients)->toBe(-1)
        ->and($profile->max_storage)->toBe(-1);
});

it('adds the new period to the end date only when buying the same plan as the latest one', function (
    bool $samePlan,
    SubscriptionStatus $previousStatus,
    string $endsAt,
    string $expectedEndsAt,
): void {
    Carbon::setTestNow('2026-07-04 12:00:00');

    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => Carbon::parse($endsAt),
    ]);
    $plan = SubscriptionPlan::factory()->create(['price' => 25.0, 'is_active' => true, 'has_1_month' => true]);
    $previousPlan = $samePlan ? $plan : SubscriptionPlan::factory()->create();

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $previousPlan->id,
        'status' => $previousStatus,
    ]);
    // A newer row without a plan (manual days) is not the latest plan subscription.
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => null]);

    app(TherapistSelfSubscriptionService::class)->subscribe(selfSubscribeData($profile, $plan));

    expect($profile->refresh()->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt);

    Carbon::setTestNow();
})->with([
    'same plan, active' => [true, SubscriptionStatus::Active, '2026-07-09 12:00:00', '2026-08-08 12:00:00'],
    'same plan, cancelled' => [true, SubscriptionStatus::Cancelled, '2026-07-09 12:00:00', '2026-08-08 12:00:00'],
    'same plan, in the grace' => [true, SubscriptionStatus::Expired, '2026-07-02 12:00:00', '2026-08-01 12:00:00'],
    'same plan, read only' => [true, SubscriptionStatus::Expired, '2026-06-20 12:00:00', '2026-08-03 12:00:00'],
    'different plan' => [false, SubscriptionStatus::Active, '2026-07-09 12:00:00', '2026-08-03 12:00:00'],
    'different plan after cancel' => [false, SubscriptionStatus::Cancelled, '2026-07-09 12:00:00', '2026-08-03 12:00:00'],
]);
