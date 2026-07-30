<?php

declare(strict_types=1);

use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

it('ignores attacker-supplied role during user mass assignment', function (): void {
    $user = User::create([
        'first_name' => 'Attacker',
        'last_name' => 'User',
        'email' => 'attacker-'.uniqid().'@example.test',
        'password' => Hash::make('password'),
        'role' => UserRole::Admin->value,
        'is_active' => true,
    ]);

    expect($user->fresh()->role)->toBe(UserRole::Therapist);
});

it('ignores attacker-supplied role during user mass update', function (): void {
    $user = User::factory()->patient()->create();

    $user->update([
        'first_name' => 'Changed',
        'role' => UserRole::Admin->value,
    ]);

    expect($user->fresh())
        ->first_name->toBe('Changed')
        ->role->toBe(UserRole::Patient);
});

it('still assigns patient role through the controlled repository path', function (): void {
    $repository = app(PatientRepository::class);

    $user = $repository->createPatientUser([
        'first_name' => 'Legit',
        'middle_name' => null,
        'last_name' => 'Patient',
        'email' => null,
        'phone' => '+9617'.random_int(100000, 999999),
        'date_of_birth' => '1990-01-01',
        'gender' => 'male',
        'password' => 'temporary-password',
        'role' => UserRole::Patient,
        'is_active' => true,
    ]);

    expect($user->fresh()->role)->toBe(UserRole::Patient);
});

it('does not allow smuggled admin role through createPatientUser', function (): void {
    $repository = app(PatientRepository::class);

    $user = $repository->createPatientUser([
        'first_name' => 'Smuggled',
        'middle_name' => null,
        'last_name' => 'Role',
        'email' => null,
        'phone' => '+9617'.random_int(100000, 999999),
        'date_of_birth' => '1990-01-01',
        'gender' => 'male',
        'password' => 'temporary-password',
        'role' => UserRole::Admin,
        'is_active' => true,
    ]);

    expect($user->fresh()->role)->toBe(UserRole::Patient);
});

it('still creates therapist accounts with therapist role via CreateTherapistAction', function (): void {
    $plan = SubscriptionPlan::factory()->create();

    $profile = app(CreateTherapistAction::class)->execute(new CreateTherapistDTO(
        firstName: 'Service',
        middleName: null,
        lastName: 'Therapist',
        email: 'service-therapist-'.uniqid().'@example.test',
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LIC-'.random_int(1000, 9999),
        phone: '+9617'.random_int(1000000, 9999999),
        dateOfBirth: '1985-05-05',
        clinicAddress: 'Clinic Address',
        planId: (int) $plan->id,
        durationMonths: 1,
    ));

    expect($profile->user->fresh()->role)->toBe(UserRole::Therapist);
});
