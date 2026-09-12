<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Domains\Users\Policies\UserPolicy;

it('allows an admin to view and create admin users', function (): void {
    $admin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue();
});

it('allows an admin to update another admin and themselves', function (): void {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->update($admin, $admin))->toBeTrue()
        ->and($policy->update($admin, $otherAdmin))->toBeTrue();
});

it('denies updating a therapist through UserPolicy', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    $policy = new UserPolicy;

    expect($policy->update($admin, $therapist))->toBeFalse();
});

it('always denies deleting admin users for now', function (): void {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $policy = new UserPolicy;

    expect($policy->delete($admin, $otherAdmin))->toBeFalse()
        ->and($policy->delete($admin, $admin))->toBeFalse();
});

it('denies therapists from listing or creating admin users', function (): void {
    $therapist = User::factory()->therapist()->create();
    $policy = new UserPolicy;

    expect($policy->viewAny($therapist))->toBeFalse()
        ->and($policy->create($therapist))->toBeFalse()
        ->and($policy->update($therapist, $therapist))->toBeFalse();
});

it('allows users to update their own password and profile', function (): void {
    $policy = new UserPolicy;

    $admin = new User;
    $admin->forceFill(['id' => 1, 'role' => \App\Domains\Users\Enums\UserRole::Admin]);

    $therapist = new User;
    $therapist->forceFill(['id' => 2, 'role' => \App\Domains\Users\Enums\UserRole::Therapist]);
    $therapist->setRelation('therapistProfile', new \App\Domains\Therapists\Models\TherapistProfile([
        'user_id' => 2,
        'type' => \App\Domains\Therapists\Enums\TherapistType::PhysicalTherapist,
    ]));

    $patient = new User;
    $patient->forceFill(['id' => 3, 'role' => \App\Domains\Users\Enums\UserRole::Patient]);

    $otherPatient = new User;
    $otherPatient->forceFill(['id' => 4, 'role' => \App\Domains\Users\Enums\UserRole::Patient]);

    expect($policy->updatePassword($admin, $admin))->toBeTrue()
        ->and($policy->updateProfile($admin, $admin))->toBeTrue()
        ->and($policy->updatePassword($therapist, $therapist))->toBeTrue()
        ->and($policy->updateProfile($therapist, $therapist))->toBeTrue()
        ->and($policy->updatePassword($patient, $patient))->toBeTrue()
        ->and($policy->updateProfile($patient, $patient))->toBeTrue()
        ->and($policy->updatePassword($patient, $otherPatient))->toBeFalse()
        ->and($policy->updateProfile($patient, $otherPatient))->toBeFalse();
});
