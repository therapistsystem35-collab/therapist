<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanUsageGuard;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;

it('skips patient limit check when plan max_patients is -1', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'max_patients' => 100,
        'max_storage_mb' => 1024,
    ]);
    $plan->forceFill(['max_patients' => -1])->saveQuietly();

    Patient::factory()->count(50)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(SubscriptionPlanUsageGuard::class)->assertFitsCurrentUsage(
        $plan->fresh(),
        (int) $profile->user_id,
    );

    expect(true)->toBeTrue();
});

it('maps unlimited plan limits to -1 for therapist profile', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->make([
        'max_patients' => -1,
        'max_storage_mb' => -1,
    ]);

    expect(app(SubscriptionPlanUsageGuard::class)->profileLimitsFromPlan($plan, (int) $profile->user_id))->toBe([
        'max_patients' => -1,
        'max_storage' => -1,
    ]);
});

it('maps finite plan limits to profile values', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->make([
        'max_patients' => 75,
        'max_storage_mb' => 2048,
    ]);

    expect(app(SubscriptionPlanUsageGuard::class)->profileLimitsFromPlan($plan, (int) $profile->user_id))->toBe([
        'max_patients' => 75,
        'max_storage' => 2048,
    ]);
});

it('includes patient and storage quota extras when mapping profile limits', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->make([
        'max_patients' => 500,
        'max_storage_mb' => 1024,
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 50,
    ]);
    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Storage->value,
        'number' => 256,
    ]);

    expect(app(SubscriptionPlanUsageGuard::class)->profileLimitsFromPlan($plan, (int) $profile->user_id))->toBe([
        'max_patients' => 550,
        'max_storage' => 1280,
    ]);
});

it('allows assign when plan alone is below usage but plan plus patient extras cover it', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'max_patients' => 5,
        'max_storage_mb' => 10240,
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 2,
    ]);

    Patient::factory()->count(6)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(SubscriptionPlanUsageGuard::class)->assertFitsCurrentUsage(
        $plan,
        (int) $profile->user_id,
        SubscriptionPlanUsageGuard::AUDIENCE_ADMIN,
    );

    expect(true)->toBeTrue();
});

it('rejects when plan plus patient extras still below current usage', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'max_patients' => 5,
        'max_storage_mb' => 10240,
    ]);

    QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 2,
    ]);

    Patient::factory()->count(8)->create([
        'therapist_id' => $profile->user_id,
    ]);

    expect(fn () => app(SubscriptionPlanUsageGuard::class)->assertFitsCurrentUsage(
        $plan,
        (int) $profile->user_id,
        SubscriptionPlanUsageGuard::AUDIENCE_ADMIN,
    ))->toThrow(
        \DomainException::class,
        'This plan allows up to 5 patients (+2 extra = 7), but the therapist already has 8.',
    );
});

it('throws admin audience message when storage exceeds plan limit', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'max_patients' => 100,
        'max_storage_mb' => 10,
    ]);

    FileUsage::query()->create([
        'user_id' => $profile->user_id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.pdf',
        'file_size' => 12 * 1024 * 1024,
        'file_path' => 'patients/1/large.pdf',
    ]);

    expect(fn () => app(SubscriptionPlanUsageGuard::class)->assertFitsCurrentUsage(
        $plan,
        (int) $profile->user_id,
        SubscriptionPlanUsageGuard::AUDIENCE_ADMIN,
    ))->toThrow(\DomainException::class, 'the therapist already uses 12 MB');
});
