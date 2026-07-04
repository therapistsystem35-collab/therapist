<?php

declare(strict_types=1);

use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistProfileUsageGuard;

it('rejects when therapist patient count is at the profile max_patients', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 2,
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $profile->user_id,
    ]);

    expect(fn () => app(TherapistProfileUsageGuard::class)->assertCanAddPatient((int) $profile->user_id))
        ->toThrow(PatientLimitExceededException::class, 'You have reached your patient limit (2)');
});

it('allows adding a patient when count is below max_patients', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 10,
    ]);

    Patient::factory()->count(9)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(TherapistProfileUsageGuard::class)->assertCanAddPatient((int) $profile->user_id);

    expect(true)->toBeTrue();
});

it('skips patient limit check when max_patients is -1', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => -1,
    ]);

    Patient::factory()->count(25)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(TherapistProfileUsageGuard::class)->assertCanAddPatient((int) $profile->user_id);

    expect(true)->toBeTrue();
});

it('throws admin audience message when therapist is at patient limit', function (): void {
    $profile = TherapistProfile::factory()->create([
        'max_patients' => 1,
    ]);

    Patient::factory()->create([
        'therapist_id' => $profile->user_id,
    ]);

    expect(fn () => app(TherapistProfileUsageGuard::class)->assertCanAddPatient(
        (int) $profile->user_id,
        TherapistProfileUsageGuard::AUDIENCE_ADMIN,
    ))->toThrow(
        PatientLimitExceededException::class,
        'This therapist has reached their patient limit (1). Increase their limit before adding more patients.',
    );
});
