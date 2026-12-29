<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

function assignPlanData(TherapistProfile $profile, SubscriptionPlan $plan, int $durationMonths = 12): AssignPlanSubscriptionData
{
    return new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        planId: (int) $plan->id,
        durationMonths: $durationMonths,
        discountId: null,
    );
}

function planForAssignment(array $overrides = []): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create(array_merge([
        'has_1_month' => false,
        'has_12_month' => true,
        'price' => 15,
    ], $overrides));
}

it('assigns a plan subscription and resets the window from now with the selected duration', function (): void {
    $this->freezeTime();

    // A still-active future end date must be discarded and reset from now.
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(3),
    ]);
    $plan = planForAssignment([
        'max_patients' => 50,
        'max_storage_mb' => 1024,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(12),
    );

    /** @var TherapistSubscriptionAssignmentService $service */
    $service = app(TherapistSubscriptionAssignmentService::class);

    $subscription = $service->assignPlan(assignPlanData($profile, $plan));

    $profile->refresh();

    expect($subscription)->toBeInstanceOf(Subscription::class)
        ->and((int) $subscription->therapist_id)->toBe((int) $profile->user_id)
        ->and((int) $subscription->plan_id)->toBe((int) $plan->id)
        ->and($subscription->duration)->toBe(12)
        ->and($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and((float) $subscription->total_price)->toBe(180.0)
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($profile->max_patients)->toBe(50)
        ->and($profile->max_storage)->toBe(1024)
        ->and(DB::table('subscriptions')->where('therapist_id', $profile->user_id)->count())->toBe(1);

    $payment = Payment::query()->where('subscription_id', $subscription->id)->first();

    expect($payment)->not->toBeNull()
        ->and($payment?->payment_provider)->toBe(DemoSubscriptionPaymentGateway::PROVIDER)
        ->and($payment?->status)->toBe(PaymentStatus::Paid)
        ->and($payment?->currency)->toBe('USD')
        ->and($payment?->transaction_id)->toStartWith('demo_')
        ->and($payment?->invoice_number)->toBe(sprintf('INV-%s-%06d', now()->format('Y'), (int) $subscription->id))
        ->and($payment?->notes)->toContain('Demo payment')
        ->and($payment?->paid_at)->not->toBeNull()
        ->and($payment?->failed_at)->toBeNull()
        ->and($payment?->provider_response)->toBeArray()
        ->and($payment?->provider_response['status'] ?? null)->toBe('succeeded')
        ->and($payment?->provider_response['invoice_number'] ?? null)->toBe($payment?->invoice_number)
        ->and($payment?->provider_response['card']['last4'] ?? null)->toBe('4242');
});

it('rejects plan assignment when therapist patient count exceeds plan max_patients', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = planForAssignment(['max_patients' => 2, 'max_storage_mb' => 10240]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $profile->user_id,
    ]);

    $service = app(TherapistSubscriptionAssignmentService::class);

    expect(fn () => $service->assignPlan(assignPlanData($profile, $plan)))
        ->toThrow(DomainException::class, 'This plan allows up to 2 patients, but the therapist already has 3.');

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('rejects plan assignment when file_usage exceeds plan max_storage_mb', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = planForAssignment(['max_patients' => 100, 'max_storage_mb' => 10]);

    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.pdf',
        'file_size' => 11 * 1024 * 1024,
        'file_path' => 'patients/1/large.pdf',
    ]);

    $service = app(TherapistSubscriptionAssignmentService::class);

    expect(fn () => $service->assignPlan(assignPlanData($profile, $plan)))
        ->toThrow(DomainException::class, 'This plan allows 10 MB of storage, but the therapist already uses 11 MB.');

    expect(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('assigns plan when patient and storage usage are within plan limits', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 10,
        'max_storage' => 512,
    ]);
    $plan = planForAssignment([
        'max_patients' => 50,
        'max_storage_mb' => 1024,
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $profile->user_id,
    ]);

    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'small.pdf',
        'file_size' => 5 * 1024 * 1024,
        'file_path' => 'patients/1/small.pdf',
    ]);

    $service = app(TherapistSubscriptionAssignmentService::class);
    $service->assignPlan(assignPlanData($profile, $plan));

    $profile->refresh();

    expect($profile->max_patients)->toBe(50)
        ->and($profile->max_storage)->toBe(1024)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(1);
});

it('assigns plan using plan max plus existing patient quota extras', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 10,
        'max_storage' => 512,
    ]);
    $plan = planForAssignment([
        'max_patients' => 5,
        'max_storage_mb' => 1024,
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 3,
    ]);

    Patient::factory()->count(7)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(TherapistSubscriptionAssignmentService::class)->assignPlan(assignPlanData($profile, $plan));

    expect($profile->fresh()->max_patients)->toBe(8)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(1);
});

it('assigns a plan using duration_days and prices the plan once', function (): void {
    $this->freezeTime();

    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(3),
    ]);
    $plan = planForAssignment([
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'price' => 15,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(3);

    /** @var TherapistSubscriptionAssignmentService $service */
    $service = app(TherapistSubscriptionAssignmentService::class);

    $subscription = $service->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        planId: (int) $plan->id,
        durationMonths: null,
        durationDays: 3,
        discountId: null,
    ));

    $profile->refresh();

    expect($subscription)->toBeInstanceOf(Subscription::class)
        ->and($subscription->duration)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(15.0)
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($subscription->plan_json['duration_days'] ?? null)->toBe(3);
});

it('cancels the previous active subscription when assigning a new plan', function (): void {
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(10),
    ]);
    $plan = planForAssignment();

    $service = app(TherapistSubscriptionAssignmentService::class);

    $first = $service->assignPlan(assignPlanData($profile, $plan, 12));
    $second = $service->assignPlan(assignPlanData($profile, $plan, 12));

    $first->refresh();
    $second->refresh();

    expect($first->status)->toBe(SubscriptionStatus::Cancelled)
        ->and($first->cancelled_at)->not->toBeNull()
        ->and($second->status)->toBe(SubscriptionStatus::Active)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(2);
});
