<?php

declare(strict_types=1);

use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('resolves a typed guest name to the single owned patient with that full name', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Hsen',
        'middle_name' => null,
        'last_name' => 'Najdi',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
        $therapistUser->id,
        'hsen najdi',
        app(PhysioPatientListRepository::class),
    );

    expect($resolution->isGuest)->toBeFalse()
        ->and($resolution->isAmbiguous)->toBeFalse()
        ->and($resolution->patientId)->toBe($patient->id);
});

it('marks a typed guest name ambiguous when two owned patients share it', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);

    foreach (range(1, 2) as $unused) {
        $patientUser = User::factory()->patient()->create([
            'first_name' => 'Sam',
            'middle_name' => null,
            'last_name' => 'Lee',
        ]);
        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);
    }

    $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
        $therapistUser->id,
        'Sam Lee',
        app(PhysioPatientListRepository::class),
    );

    expect($resolution->isAmbiguous)->toBeTrue()
        ->and($resolution->isGuest)->toBeFalse()
        ->and($resolution->patientId)->toBeNull();
});

it('keeps a typed guest name as walk-in when no owned patient matches', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);

    $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
        $therapistUser->id,
        'Walk-In Sam',
        app(PhysioPatientListRepository::class),
    );

    expect($resolution->isGuest)->toBeTrue()
        ->and($resolution->isAmbiguous)->toBeFalse()
        ->and($resolution->patientId)->toBeNull();
});

it('matches exact full name when a middle name is present (SQL path)', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Maya',
        'middle_name' => 'El',
        'last_name' => 'Khoury',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    // Decoy with same first+last but no middle — must not match.
    $decoyUser = User::factory()->patient()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Khoury',
    ]);
    Patient::factory()->create([
        'user_id' => $decoyUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
        $therapistUser->id,
        'maya el khoury',
        app(PhysioPatientListRepository::class),
    );

    expect($resolution->isGuest)->toBeFalse()
        ->and($resolution->isAmbiguous)->toBeFalse()
        ->and($resolution->patientId)->toBe($patient->id);
});
