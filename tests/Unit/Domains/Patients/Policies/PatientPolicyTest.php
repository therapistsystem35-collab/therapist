<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Policies\PatientPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function makePolicyTestUser(int $id, UserRole $role): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => $role,
    ]);

    if ($role === UserRole::Therapist) {
        $user->setRelation('therapistProfile', new TherapistProfile([
            'user_id' => $id,
            'type' => TherapistType::PhysicalTherapist,
        ]));
    }

    return $user;
}

function makePolicyTestPatient(int $id, int $therapistId, int $patientUserId): Patient
{
    $patient = new Patient;
    $patient->forceFill([
        'id' => $id,
        'therapist_id' => $therapistId,
        'user_id' => $patientUserId,
    ]);

    return $patient;
}

it('allows admin full access on PatientPolicy', function (): void {
    $admin = makePolicyTestUser(1, UserRole::Admin);
    $patient = makePolicyTestPatient(10, 20, 30);
    $policy = new PatientPolicy;

    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->view($admin, $patient))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->link($admin))->toBeTrue()
        ->and($policy->update($admin, $patient))->toBeTrue()
        ->and($policy->unlink($admin, $patient))->toBeTrue()
        ->and($policy->delete($admin, $patient))->toBeTrue()
        ->and($policy->forceDelete($admin, $patient))->toBeTrue()
        ->and($policy->updateReportsAccess($admin, $patient))->toBeTrue();
});

it('allows physio access only to their own patients', function (): void {
    $physio = makePolicyTestUser(20, UserRole::Therapist);
    $otherPhysio = makePolicyTestUser(21, UserRole::Therapist);
    $patient = makePolicyTestPatient(10, 20, 30);
    $policy = new PatientPolicy;

    expect($policy->viewAny($physio))->toBeTrue()
        ->and($policy->create($physio))->toBeTrue()
        ->and($policy->link($physio))->toBeTrue()
        ->and($policy->view($physio, $patient))->toBeTrue()
        ->and($policy->update($physio, $patient))->toBeTrue()
        ->and($policy->unlink($physio, $patient))->toBeTrue()
        ->and($policy->delete($physio, $patient))->toBeTrue()
        ->and($policy->forceDelete($physio, $patient))->toBeFalse()
        ->and($policy->updateReportsAccess($physio, $patient))->toBeTrue();

    // Intruder physio
    expect($policy->view($otherPhysio, $patient))->toBeFalse()
        ->and($policy->update($otherPhysio, $patient))->toBeFalse()
        ->and($policy->unlink($otherPhysio, $patient))->toBeFalse()
        ->and($policy->delete($otherPhysio, $patient))->toBeFalse()
        ->and($policy->forceDelete($otherPhysio, $patient))->toBeFalse();
});

it('allows patient to view and update their own record only', function (): void {
    $patientUser = makePolicyTestUser(30, UserRole::Patient);
    $otherPatientUser = makePolicyTestUser(31, UserRole::Patient);
    $patient = makePolicyTestPatient(10, 20, 30);
    $policy = new PatientPolicy;

    expect($policy->viewAny($patientUser))->toBeFalse()
        ->and($policy->create($patientUser))->toBeFalse()
        ->and($policy->link($patientUser))->toBeFalse()
        ->and($policy->view($patientUser, $patient))->toBeTrue()
        ->and($policy->update($patientUser, $patient))->toBeTrue()
        ->and($policy->unlink($patientUser, $patient))->toBeFalse()
        ->and($policy->delete($patientUser, $patient))->toBeFalse()
        ->and($policy->forceDelete($patientUser, $patient))->toBeFalse()
        ->and($policy->updateReportsAccess($patientUser, $patient))->toBeTrue();

    // Other patient user
    expect($policy->view($otherPatientUser, $patient))->toBeFalse()
        ->and($policy->update($otherPatientUser, $patient))->toBeFalse();
});
