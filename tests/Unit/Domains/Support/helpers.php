<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

function makeTherapistProfile(): TherapistProfile
{
    return TherapistProfile::factory()->create();
}

function linkPatientToTherapist(Patient $patient, int $therapistUserId): void
{
    $therapistProfileId = (int) TherapistProfile::query()
        ->where('user_id', $therapistUserId)
        ->value('id');

    DB::table('patient_therapist_visits')->insert([
        'patient_id' => $patient->id,
        'therapist_id' => $therapistProfileId,
        'first_visited_at' => now(),
        'last_visited_at' => now(),
        'visits_count' => 1,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function makePatient(?int $therapistUserId = null): Patient
{
    $user = User::factory()->patient()->create([
        'phone' => '+961'.fake()->unique()->numerify('#######'),
    ]);

    $attributes = ['user_id' => $user->id];

    if ($therapistUserId !== null) {
        $profileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        if ($profileId !== 0) {
            $attributes['therapist_id'] = $profileId;
        }
    }

    $patient = Patient::factory()->create($attributes);

    if ($therapistUserId !== null) {
        linkPatientToTherapist($patient, $therapistUserId);
    }

    return $patient->load('user');
}

function assertRawColumnEncrypted(string $table, int $id, string $column, string $plaintext): void
{
    $raw = DB::table($table)->where('id', $id)->value($column);

    expect($raw)->not->toBe($plaintext)
        ->and((string) $raw)->toStartWith('eyJ');
}

/**
 * @return array{users: int, patients: int, guardian_patients: int}
 */
function patientCreationTableCounts(): array
{
    return [
        'users' => DB::table('users')->where('role', UserRole::Patient->value)->count(),
        'patients' => DB::table('patients')->count(),
        'guardian_patients' => DB::table('guardian_patients')->count(),
    ];
}

function therapistCreatePatientData(
    int $therapistUserId,
    array $overrides = [],
): CreatePatientData {
    return new CreatePatientData(
        therapistUserId: $overrides['therapistUserId'] ?? $therapistUserId,
        firstName: $overrides['firstName'] ?? 'Child',
        middleName: $overrides['middleName'] ?? null,
        lastName: $overrides['lastName'] ?? 'Patient',
        dateOfBirth: $overrides['dateOfBirth'] ?? '2015-04-10',
        gender: $overrides['gender'] ?? 'male',
        phone: array_key_exists('phone', $overrides) ? $overrides['phone'] : '+96170123456',
        email: $overrides['email'] ?? null,
        guardianFirstName: $overrides['guardianFirstName'] ?? null,
        guardianLastName: $overrides['guardianLastName'] ?? null,
        guardianPhone: $overrides['guardianPhone'] ?? null,
        guardianRelationship: $overrides['guardianRelationship'] ?? null,
    );
}

function adminCreatePatientData(
    int $therapistProfileId,
    array $overrides = [],
): AdminCreatePatientData {
    return new AdminCreatePatientData(
        phone: array_key_exists('phone', $overrides) ? $overrides['phone'] : '+96170987654',
        firstName: $overrides['firstName'] ?? 'Child',
        lastName: $overrides['lastName'] ?? 'Patient',
        middleName: $overrides['middleName'] ?? null,
        dateOfBirth: $overrides['dateOfBirth'] ?? '2015-04-10',
        gender: $overrides['gender'] ?? 'female',
        email: $overrides['email'] ?? null,
        therapistProfileId: $overrides['therapistProfileId'] ?? $therapistProfileId,
        existingUserId: $overrides['existingUserId'] ?? null,
        guardianFirstName: $overrides['guardianFirstName'] ?? null,
        guardianLastName: $overrides['guardianLastName'] ?? null,
        guardianPhone: $overrides['guardianPhone'] ?? null,
        guardianRelationship: $overrides['guardianRelationship'] ?? null,
    );
}

function guardianPatientData(int $therapistId, array $overrides = []): array
{
    return array_merge([
        'phone' => null,
        'firstName' => 'Minor',
        'lastName' => 'Child',
        'guardianFirstName' => 'Rana',
        'guardianLastName' => 'Haddad',
        'guardianPhone' => '+96178111111',
        'guardianRelationship' => 'mother',
    ], $overrides);
}
