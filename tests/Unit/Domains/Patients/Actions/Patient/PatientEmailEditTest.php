<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

/**
 * Build a fully-populated UpdatePatientProfileDetailsData mirroring the
 * existing patient/user values, with only the email candidate varying.
 *
 * The DTO has many required identity/demographic fields; tests only care
 * about the email field's behaviour, so the rest is mirrored from the
 * existing row to make the save a no-op for everything except email.
 */
function buildEmailDto(Patient $patient, ?string $candidateEmail): UpdatePatientProfileDetailsData
{
    $user = $patient->user;

    return new UpdatePatientProfileDetailsData(
        firstName: (string) ($user?->first_name ?? 'First'),
        middleName: $user?->middle_name,
        lastName: (string) ($user?->last_name ?? 'Last'),
        fileNo: (string) $patient->file_no,
        dateOfBirth: $user?->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
        gender: (string) ($user?->gender ?? 'male'),
        phone: (string) ($user?->phone ?? '+96100000000'),
        motherName: $patient->mother_name,
        nationality: $patient->nationality,
        address: $patient->address,
        profession: $patient->profession,
        educationalLevel: $patient->educational_level,
        maritalStatus: $patient->marital_status,
        nbChildren: $patient->nb_children,
        refferedBy: $patient->reffered_by,
        firstVisitDate: $patient->first_visit_date?->format('Y-m-d'),
        note: $patient->note,
        familyTel: $patient->family_tel,
        fatherName: $patient->father_name,
        diagnosis: $patient->diagnosis,
        referredDate: $patient->referred_date?->format('Y-m-d'),
        bloodType: $patient->blood_type,
        email: $candidateEmail,
    );
}

it('does not overwrite users.email when an email is already set', function (): void {
    $user = User::factory()->patient()->create();
    $user->forceFill(['email' => 'existing@example.com'])->save();

    $patient = Patient::factory()->create(['user_id' => $user->id]);

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, 'attacker@example.com'),
    );

    expect($user->fresh()->email)->toBe('existing@example.com');
});

it('writes the email when users.email is currently null', function (): void {
    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $user->id]);

    expect($user->fresh()->email)->toBeNull();

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, 'new@example.com'),
    );

    expect($user->fresh()->email)->toBe('new@example.com');
});

it('leaves users.email null when a blank email is passed and email was null', function (): void {
    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $user->id]);

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, null),
    );

    expect($user->fresh()->email)->toBeNull();

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, '   '),
    );

    expect($user->fresh()->email)->toBeNull();
});

it('silently skips the write when the candidate email is already used by another user', function (): void {
    $otherUser = User::factory()->patient()->create();
    $otherUser->forceFill(['email' => 'taken@example.com'])->save();

    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $user->id]);

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, 'taken@example.com'),
    );

    expect($user->fresh()->email)->toBeNull();
    expect($otherUser->fresh()->email)->toBe('taken@example.com');
});

it('updateProfileDetails does not regress identity fields when handling email', function (): void {
    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $user->id]);

    $originalFirstName = $user->first_name;

    app(IPatientService::class)->updateProfileDetails(
        $patient,
        buildEmailDto($patient, 'new@example.com'),
    );

    $fresh = $user->fresh();
    expect($fresh->email)->toBe('new@example.com')
        ->and($fresh->first_name)->toBe($originalFirstName);
});
