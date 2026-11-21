<?php

declare(strict_types=1);

use App\Domains\Patients\Enums\PatientIdentityEditBasis;
use App\Domains\Patients\Enums\PatientIdentityLockReason;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function idLockTherapist(bool $canEditPatientIdentity = false): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id])
        ->forceFill(['can_edit_patient_identity' => $canEditPatientIdentity])
        ->save();

    return $therapist;
}

/** @param array<string, mixed> $overrides */
function idLockPatientUser(array $overrides = []): User
{
    return User::factory()->patient()->create(array_merge([
        'first_name' => 'Rami',
        'middle_name' => 'K',
        'last_name' => 'Haddad',
        'date_of_birth' => '1990-04-02',
        'gender' => 'male',
        'phone' => '+961'.fake()->unique()->numerify('7######'),
        'email' => fake()->unique()->safeEmail(),
        'nationality' => 'Lebanese',
        'blood_type' => 'A+',
        'address' => 'Beirut',
    ], $overrides));
}

function idLockFollow(User $user, User $therapist): Patient
{
    return Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id]);
}

function idLockAccess(User $target, User $actor)
{
    return app(PatientIdentityService::class)->editableFieldsFor($target->fresh(), $actor);
}

it('lets a locked therapist fill blank fields only and reports the locked notice', function (): void {
    $therapist = idLockTherapist();
    $user = idLockPatientUser(['nationality' => null, 'email' => null]);
    idLockFollow($user, $therapist);

    $access = idLockAccess($user, $therapist);

    expect(array_keys($access->basisByField))->toEqualCanonicalizing(['nationality', 'email'])
        ->and($access->basisFor('email'))->toBe(PatientIdentityEditBasis::BlankFill)
        ->and($access->canEdit('first_name'))->toBeFalse()
        ->and($access->lockReason)->toBe(PatientIdentityLockReason::Locked)
        ->and($access->lockNotice())->toBe('Identity is locked. Ask admin to change it.');
});

it('shows no notice when nothing is filled yet', function (): void {
    $therapist = idLockTherapist();
    $user = User::factory()->patient()->create([
        'middle_name' => null, 'date_of_birth' => null, 'gender' => null, 'phone' => null, 'email' => null,
        'nationality' => null, 'blood_type' => null, 'address' => null, 'first_name' => '', 'last_name' => '',
    ]);
    idLockFollow($user, $therapist);

    expect(idLockAccess($user, $therapist)->lockReason)->toBe(PatientIdentityLockReason::None);
});

it('unlocks every field for the only therapist when the switch is on', function (): void {
    $therapist = idLockTherapist(canEditPatientIdentity: true);
    $user = idLockPatientUser(['blood_type' => null]);
    idLockFollow($user, $therapist);

    $access = idLockAccess($user, $therapist);

    expect(array_keys($access->basisByField))->toEqualCanonicalizing(PatientIdentityService::SHARED_IDENTITY_FIELDS)
        ->and($access->basisFor('first_name'))->toBe(PatientIdentityEditBasis::TherapistUnlocked)
        ->and($access->basisFor('blood_type'))->toBe(PatientIdentityEditBasis::BlankFill)
        ->and($access->lockReason)->toBe(PatientIdentityLockReason::None);
});

it('keeps a shared patient fill-blank only even with the switch on', function (): void {
    $therapist = idLockTherapist(canEditPatientIdentity: true);
    $user = idLockPatientUser(['address' => null]);
    idLockFollow($user, $therapist);
    idLockFollow($user, idLockTherapist());

    $access = idLockAccess($user, $therapist);

    expect(array_keys($access->basisByField))->toBe(['address'])
        ->and($access->lockReason)->toBe(PatientIdentityLockReason::Shared)
        ->and($access->lockNotice())->toBe('This patient is also followed by another practitioner. Ask admin to change identity.');
});

it('shows the locked notice for a shared patient when the switch is off', function (): void {
    $therapist = idLockTherapist();
    $user = idLockPatientUser();
    idLockFollow($user, $therapist);
    idLockFollow($user, idLockTherapist());

    expect(idLockAccess($user, $therapist)->lockReason)->toBe(PatientIdentityLockReason::Locked);
});

it('counts a deactivated row and a suspended therapist as shared', function (string $case): void {
    $therapist = idLockTherapist(canEditPatientIdentity: true);
    $other = idLockTherapist();
    $user = idLockPatientUser();
    idLockFollow($user, $therapist);
    $otherRow = idLockFollow($user, $other);

    match ($case) {
        'deactivated row' => $otherRow->forceFill(['is_active' => false])->save(),
        'suspended therapist' => $other->forceFill(['is_active' => false])->save(),
    };

    expect(idLockAccess($user, $therapist)->lockReason)->toBe(PatientIdentityLockReason::Shared)
        ->and(idLockAccess($user, $therapist)->canEdit('first_name'))->toBeFalse();
})->with(['deactivated row', 'suspended therapist']);

it('ignores another therapist row that was unlinked (soft deleted)', function (): void {
    $therapist = idLockTherapist(canEditPatientIdentity: true);
    $user = idLockPatientUser();
    idLockFollow($user, $therapist);
    idLockFollow($user, idLockTherapist())->delete();

    expect(idLockAccess($user, $therapist)->canEdit('first_name'))->toBeTrue();
});

it('gives a therapist who does not follow the user nothing', function (): void {
    $therapist = idLockTherapist(canEditPatientIdentity: true);
    $user = idLockPatientUser(['email' => null]);
    idLockFollow($user, idLockTherapist());

    expect(idLockAccess($user, $therapist)->hasEditableFields())->toBeFalse();
});

it('locks a filled phone on an unclaimed guardian-managed patient while the switch is off', function (): void {
    $therapist = idLockTherapist();
    $user = idLockPatientUser(['account_claimed_at' => null]);
    $patient = idLockFollow($user, $therapist);
    GuardianPatient::factory()->create([
        'guardian_user_id' => User::factory()->patient()->create()->id,
        'patient_id' => $patient->id,
    ]);

    expect(idLockAccess($user, $therapist)->canEdit('phone'))->toBeFalse();
});

it('gives admin, the patient and an active guardian every field with their own basis', function (): void {
    $user = idLockPatientUser();
    $patient = idLockFollow($user, idLockTherapist());
    $guardian = User::factory()->patient()->create();
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $patient->id]);

    $admin = User::factory()->admin()->create();
    $stranger = User::factory()->patient()->create();

    expect(idLockAccess($user, $admin)->basisFor('first_name'))->toBe(PatientIdentityEditBasis::Admin)
        ->and(idLockAccess($user, $user)->basisFor('first_name'))->toBe(PatientIdentityEditBasis::Patient)
        ->and(idLockAccess($user, $guardian)->basisFor('first_name'))->toBe(PatientIdentityEditBasis::Guardian)
        ->and(idLockAccess($user, $stranger)->hasEditableFields())->toBeFalse();
});
