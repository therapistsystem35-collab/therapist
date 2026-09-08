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
use Illuminate\Support\Carbon;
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
): User {
    return app(UpdateSharedPatientIdentityAction::class)->execute(
        $userId,
        $data,
        $actorUserId,
        $actorRole,
    );
}

function linkedTherapistPatient(array $userOverrides = []): array
{
    $therapist = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->create(['user_id' => $therapist->id]);
    $user = User::factory()->patient()->create($userOverrides);
    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapistProfile->user_id,
    ]);

    return compact('therapist', 'therapistProfile', 'user', 'patient');
}

it('allows a patient to edit their own identity', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'account_claimed_at' => now(),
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
    $patient = Patient::factory()->create([
        'user_id' => $childUser->id,
    ]);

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

it('allows a therapist to fill a blank field on an unclaimed account', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'first_name' => 'Before',
        'account_claimed_at' => null,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['bloodType' => 'A+']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->blood_type)->toBe('A+');

    expect(AuditLog::query()
        ->where('action', 'patient.identity_field_updated')
        ->where('entity_id', $user->id)
        ->where('new_values->field', 'blood_type')
        ->exists())->toBeTrue();
});

it('blocks a therapist from editing a field that already has a value', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'first_name' => 'Before',
        'account_claimed_at' => null,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'TherapistEdit']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('allows a therapist to fill a blank field on a claimed account', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'blood_type' => null,
        'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['bloodType' => 'A+']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->blood_type)->toBe('A+');
});

it('blocks a therapist from editing a set field on a claimed account', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'first_name' => 'Before',
        'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'TherapistEdit']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('blocks an unlinked therapist regardless of blank or claimed state', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $therapist->id]);

    $user = User::factory()->patient()->create([
        'blood_type' => null,
        'account_claimed_at' => null,
    ]);

    Patient::factory()->create([
        'user_id' => $user->id,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['bloodType' => 'A+']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('allows a therapist to fill phone while it is blank on an unclaimed account', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'phone' => null,
        'account_claimed_at' => null,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96171111111']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->phone)->toBe('+96171111111');
});

it('blocks a therapist from changing phone once it has a value', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'phone' => '+96170000001',
        'account_claimed_at' => null,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['phone' => '+96171111111']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('rejects the whole call when a therapist mixes one blank field and one set field', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'first_name' => 'AlreadySet',
        'blood_type' => null,
        'account_claimed_at' => null,
    ]);

    expect(fn () => runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData([
            'firstName' => 'NewName',
            'bloodType' => 'A+',
        ]),
        (int) $therapist->id,
        UserRole::Therapist->value,
    ))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $user->refresh();

    expect($user->first_name)->toBe('AlreadySet')
        ->and($user->blood_type)->toBeNull();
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

    assertRawColumnEncrypted('users', (int) $user->id, 'address', 'Tripoli');
});

it('allows an admin to edit identity at any time', function (): void {
    $admin = User::factory()->admin()->create();

    $user = User::factory()->patient()->create([
        'first_name' => 'Locked',
        'account_claimed_at' => now(),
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

it('allows a therapist to fill email while it is blank on an unclaimed account', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'email' => null,
        'account_claimed_at' => null,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['email' => 'new@example.com']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->email)->toBe('new@example.com');
});

it('treats encrypted address as blank when null and allows therapist fill', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'address' => null,
        'account_claimed_at' => null,
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['address' => 'Tripoli']),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->address)->toBe('Tripoli');

    assertRawColumnEncrypted('users', (int) $user->id, 'address', 'Tripoli');
});

it('stores therapist-filled address encrypted at rest', function (): void {
    ['therapist' => $therapist, 'user' => $user] = linkedTherapistPatient([
        'address' => null,
        'account_claimed_at' => null,
    ]);

    $plaintext = 'tarik matar';

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['address' => $plaintext]),
        (int) $therapist->id,
        UserRole::Therapist->value,
    );

    expect($updated->address)->toBe($plaintext);

    assertRawColumnEncrypted('users', (int) $user->id, 'address', $plaintext);
});

it('allows a patient to edit identity after claiming their account', function (): void {
    $user = User::factory()->patient()->create([
        'first_name' => 'Before',
        'account_claimed_at' => Carbon::parse('2026-06-20 10:00:00'),
    ]);

    $updated = runSharedIdentityUpdate(
        (int) $user->id,
        sharedIdentityData(['firstName' => 'AfterClaim']),
        (int) $user->id,
        UserRole::Patient->value,
    );

    expect($updated->first_name)->toBe('AfterClaim');
});
