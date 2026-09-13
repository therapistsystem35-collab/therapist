<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

it('eager-loads injuries scoped to the patient therapist without referencing patients table', function (): void {
    $sharedUser = User::factory()->patient()->create();

    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    $patientForA = Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
    ]);

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistB->user_id,
    ]);

    Injury::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
        'status' => 'active',
    ]);

    Injury::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistB->user_id,
        'status' => 'active',
    ]);

    $patientForA->load('injuries');

    expect($patientForA->injuries)->toHaveCount(1)
        ->and((int) $patientForA->injuries->first()->therapist_id)->toBe((int) $therapistA->user_id);
});

it('does not treat another therapist open case as active for this patient row', function (): void {
    $sharedUser = User::factory()->patient()->create();

    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    $patientForA = Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
    ]);

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistB->user_id,
    ]);

    Injury::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
        'status' => 'active',
    ]);

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patientForA->id))->toBeTrue();

    $patientForB = Patient::query()
        ->where('user_id', $sharedUser->id)
        ->where('therapist_id', $therapistB->user_id)
        ->firstOrFail();

    expect(app(PatientRelationshipGuardRepository::class)->hasActiveInjury($patientForB->id))->toBeFalse()
        ->and($patientForB->injuries)->toHaveCount(0);
});

it('countOpenCasesForTherapist ignores open cases owned by another therapist for the same user', function (): void {
    Cache::flush();

    $sharedUser = User::factory()->patient()->create();

    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
    ]);

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistB->user_id,
    ]);

    Injury::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistA->user_id,
        'status' => 'active',
    ]);

    expect(app(PatientCaseMetricsRepository::class)->countOpenCasesForTherapist($therapistA->user_id))->toBe(1)
        ->and(app(PatientCaseMetricsRepository::class)->countOpenCasesForTherapist($therapistB->user_id))->toBe(0);
});
