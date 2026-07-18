<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\CheckTherapistDeletableAction;
use App\Domains\Therapists\Models\TherapistProfile;

it('allows deletion when therapist has no blocking records', function () {
    $profile = TherapistProfile::factory()->create();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});

it('blocks deletion when therapist has active patient records', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->not->toBeEmpty();
});

it('allows deletion when only soft-deleted patient relationships remain', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    $patient = \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);
    $patient->delete();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});

it('allows deletion when therapist has clinical records but no active patients', function () {
    $profile = TherapistProfile::factory()->create();

    \App\Domains\Appointments\Models\AppointmentSchedule::query()->create([
        'therapist_id' => $profile->user_id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'status' => 'scheduled',
        'type' => 'followup',
        'guest_patient_name' => 'Walk-in Guest',
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});
