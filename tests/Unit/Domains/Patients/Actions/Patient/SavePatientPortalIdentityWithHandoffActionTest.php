<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Notification as NotificationFacade;

it('returns handoff confirmation without persisting phone when guardian-managed and phone was blank', function (): void {
    NotificationFacade::fake();

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => null,
        'account_claimed_at' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $guardian = User::factory()->patient()->create(['phone' => '+96170123456']);
    GuardianPatient::query()->create([
        'patient_id' => $patient->id,
        'guardian_user_id' => $guardian->id,
        'relationship' => 'mother',
    ]);

    $result = app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
        new SavePatientPortalIdentityWithHandoffData(
            patientId: (int) $patient->id,
            userId: (int) $patientUser->id,
            actorUserId: (int) $therapist->id,
            actorRole: UserRole::Therapist->value,
            mode: PortalIdentitySaveMode::IdentityOnly,
            skipHandoffConfirm: false,
            identity: new UpdateSharedPatientIdentityData(phone: '+96170999888'),
        ),
    );

    expect($result->requiresHandoffConfirmation)->toBeTrue()
        ->and($result->saved)->toBeFalse()
        ->and($patientUser->fresh()->phone)->toBeNull();
});

it('persists phone and does not require handoff when skipHandoffConfirm is true', function (): void {
    NotificationFacade::fake();

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => null,
        'account_claimed_at' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $guardian = User::factory()->patient()->create(['phone' => '+96170123457']);
    GuardianPatient::query()->create([
        'patient_id' => $patient->id,
        'guardian_user_id' => $guardian->id,
        'relationship' => 'father',
    ]);

    $result = app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
        new SavePatientPortalIdentityWithHandoffData(
            patientId: (int) $patient->id,
            userId: (int) $patientUser->id,
            actorUserId: (int) $therapist->id,
            actorRole: UserRole::Therapist->value,
            mode: PortalIdentitySaveMode::Overview,
            skipHandoffConfirm: true,
            identity: new UpdateSharedPatientIdentityData(phone: '+96170999777'),
            overviewProfileAttributes: [
                'emergency_contact_name' => 'Emergency Contact',
            ],
        ),
    );

    expect($result->requiresHandoffConfirmation)->toBeFalse()
        ->and($result->saved)->toBeTrue()
        ->and($patientUser->fresh()->phone)->toBe('+96170999777')
        ->and($patient->fresh()->emergency_contact_name)->toBe('Emergency Contact');
});

it('does not write overview attrs when handoff confirmation is still required', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => null,
        'account_claimed_at' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'emergency_contact_name' => null,
    ]);

    $guardian = User::factory()->patient()->create(['phone' => '+96170123458']);
    GuardianPatient::query()->create([
        'patient_id' => $patient->id,
        'guardian_user_id' => $guardian->id,
        'relationship' => 'mother',
    ]);

    $result = app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
        new SavePatientPortalIdentityWithHandoffData(
            patientId: (int) $patient->id,
            userId: (int) $patientUser->id,
            actorUserId: (int) $therapist->id,
            actorRole: UserRole::Therapist->value,
            mode: PortalIdentitySaveMode::Overview,
            skipHandoffConfirm: false,
            identity: new UpdateSharedPatientIdentityData(phone: '+96170999666'),
            overviewProfileAttributes: [
                'emergency_contact_name' => 'Should Not Persist',
            ],
        ),
    );

    expect($result->requiresHandoffConfirmation)->toBeTrue()
        ->and($patient->fresh()->emergency_contact_name)->toBeNull()
        ->and($patientUser->fresh()->phone)->toBeNull();
});
