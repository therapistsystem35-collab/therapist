<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

function sharedIdentityData(array $overrides = []): UpdateSharedPatientIdentityData
{
    return new UpdateSharedPatientIdentityData(
        firstName: $overrides['firstName'] ?? null,
        lastName: $overrides['lastName'] ?? null,
        middleName: $overrides['middleName'] ?? null,
        dateOfBirth: $overrides['dateOfBirth'] ?? null,
        gender: $overrides['gender'] ?? null,
        phone: $overrides['phone'] ?? null,
        email: $overrides['email'] ?? null,
        nationality: $overrides['nationality'] ?? null,
        bloodType: $overrides['bloodType'] ?? null,
        address: $overrides['address'] ?? null,
    );
}

function runSharedIdentityUpdate(
    int $userId,
    UpdateSharedPatientIdentityData $data,
    int $actorUserId,
    string $actorRole,
    ?int $therapistPatientRecordId = null,
): User {
    return app(UpdateSharedPatientIdentityAction::class)->execute(
        $userId,
        $data,
        $actorUserId,
        $actorRole,
        $therapistPatientRecordId,
    );
}

it('allows a patient to edit their own identity', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'Janet']),
        (int) $user->id,
        UserRole::Patient->value,
    );

    expect($updated->first_name)->toBe('Janet')
        ->and($updated->last_name)->toBe('Doe');
});

it('allows a guardian to edit their ward identity', function (): void {
    $childUser = User::factory()->patient()->create(['first_name' => 'Child']);
    $guardian = User::factory()->patient()->create();
    $patient = Patient::factory()->create(['user_id' => $childUser->id]);

    GuardianPatient::factory()->create([
        'guardian_user_id' => $guardian->id,
        'patient_id' => $patient->id,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $childUser->id,
        sharedIdentityData(['firstName' => 'UpdatedChild']),
        (int) $guardian->id,
        UserRole::Patient->value,
    );

    expect($updated->first_name)->toBe('UpdatedChild');
});

it('blocks a therapist from editing non-phone identity fields post-creation', function (): void {
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'first_name' => 'Before',
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->id,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'TherapistEdit']),
        (int) $therapist->id,
        UserRole::Therapist->value,
        (int) $patient->id,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('allows a therapist to edit phone within the 2-hour grace window', function (): void {
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'phone' => '+96170000001',
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->id,
        'created_at' => now()->subHour(),
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96171111111']),
        (int) $therapist->id,
        UserRole::Therapist->value,
        (int) $patient->id,
    );

    expect($updated->phone)->toBe('+96171111111');
});

it('blocks a therapist from editing phone after the grace window', function (): void {
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'phone' => '+96170000001',
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->id,
        'created_at' => now()->subHours(3),
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96171111111']),
        (int) $therapist->id,
        UserRole::Therapist->value,
        (int) $patient->id,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('gives each therapist relationship its own phone grace window', function (): void {
    $therapistA = User::factory()->therapist()->create();
    $profileA = TherapistProfile::factory()->create(['user_id' => $therapistA->id]);
    $therapistB = User::factory()->therapist()->create();
    $profileB = TherapistProfile::factory()->create(['user_id' => $therapistB->id]);

    $user = User::factory()->patient()->create([
        'phone' => '+96170000001',
    ]);

    Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $profileA->id,
        'created_at' => now()->subDays(5),
    ]);

    $patientB = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $profileB->id,
        'created_at' => now()->subMinutes(30),
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96172222222']),
        (int) $therapistB->id,
        UserRole::Therapist->value,
        (int) $patientB->id,
    );

    expect($updated->phone)->toBe('+96172222222');
});

it('blocks a therapist from editing nationality post-creation', function (): void {
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);
    $user = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->id,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['nationality' => 'L']),
        (int) $therapist->id,
        UserRole::Therapist->value,
        (int) $patient->id,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('allows a patient to update nationality blood type and address on users', function (): void {
    $user = User::factory()->patient()->create();

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData([
            'nationality' => 'L',
            'bloodType' => 'A+',
            'address' => 'Tripoli',
        ]),
        (int) $user->id,
        UserRole::Patient->value,
    );

    expect($updated->nationality)->toBe('L')
        ->and($updated->blood_type)->toBe('A+')
        ->and($updated->address)->toBe('Tripoli');
});

it('allows an admin to edit identity at any time', function (): void {
    $admin = User::factory()->admin()->create();

    $user = User::factory()->patient()->create([
        'first_name' => 'Locked',
        'account_activated' => true,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'AdminEdit']),
        (int) $admin->id,
        UserRole::Admin->value,
    );

    expect($updated->first_name)->toBe('AdminEdit');
});

it('blocks phone collision with a different user', function (): void {
    User::factory()->patient()->create(['phone' => '+96171111111']);

    $user = User::factory()->patient()->create(['phone' => '+96172222222']);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96171111111']),
        (int) $user->id,
        UserRole::Patient->value,
    ))->toThrow(ValidationException::class);
});

it('blocks an unrelated actor from editing identity', function (): void {
    $user = User::factory()->patient()->create();
    $stranger = User::factory()->patient()->create();

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'Hacked']),
        (int) $stranger->id,
        UserRole::Patient->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('blocks an unlinked therapist from editing identity', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create(['account_activated' => false]);
    Patient::factory()->create(['user_id' => $user->id]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'Hacked']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('writes no audit rows when only unchanged fields are supplied', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
    ]);

    runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'Jane', 'lastName' => 'Doe']),
        (int) $user->id,
        UserRole::Patient->value,
    );

    expect(AuditLog::query()
        ->where('action', 'patient.identity_field_updated')
        ->where('entity_id', $user->id)
        ->count())->toBe(0);
});

it('writes one audit log row when only one field changes', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'stay@example.com',
    ]);

    runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'Janet']),
        (int) $user->id,
        UserRole::Patient->value,
    );

    $logs = AuditLog::query()
        ->where('action', 'patient.identity_field_updated')
        ->where('entity_id', $user->id)
        ->get();

    expect($logs)->toHaveCount(1)
        ->and($logs[0]->old_values['field'])->toBe('first_name')
        ->and($logs[0]->new_values['field'])->toBe('first_name');
});

it('writes one audit log row per changed field', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'phone' => '+96170000001',
    ]);

    runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData([
            'firstName' => 'Janet',
            'lastName' => 'Smith',
        ]),
        (int) $user->id,
        UserRole::Patient->value,
    );

    $logs = AuditLog::query()
        ->where('action', 'patient.identity_field_updated')
        ->where('entity_id', $user->id)
        ->orderBy('id')
        ->get();

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->old_values)->toMatchArray([
            'field' => 'first_name',
            'value' => 'Jane',
            'actor_role' => UserRole::Patient->value,
        ])
        ->and($logs[0]->new_values)->toMatchArray([
            'field' => 'first_name',
            'value' => 'Janet',
            'actor_role' => UserRole::Patient->value,
        ])
        ->and($logs[1]->old_values['field'])->toBe('last_name');
});

it('allows a patient to overwrite their own email', function (): void {
    $user = User::factory()->patient()->create([
        'email' => 'old@example.com',
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['email' => 'new@example.com']),
        (int) $user->id,
        UserRole::Patient->value,
    );

    expect($updated->email)->toBe('new@example.com');
});

it('blocks a therapist from changing email post-creation', function (): void {
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'email' => null,
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->id,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['email' => 'new@example.com']),
        (int) $therapist->id,
        UserRole::Therapist->value,
        (int) $patient->id,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
