<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanUsageGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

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
    $plan = SubscriptionPlan::factory()->make([
        'max_patients' => -1,
        'max_storage_mb' => -1,
    ]);

    expect(SubscriptionPlanUsageGuard::profileLimitsFromPlan($plan))->toBe([
        'max_patients' => -1,
        'max_storage' => -1,
    ]);
});

it('maps finite plan limits to profile values', function (): void {
    $plan = SubscriptionPlan::factory()->make([
        'max_patients' => 75,
        'max_storage_mb' => 2048,
    ]);

    expect(SubscriptionPlanUsageGuard::profileLimitsFromPlan($plan))->toBe([
        'max_patients' => 75,
        'max_storage' => 2048,
    ]);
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
