<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function patientProfileApiForm(User $user, array $overrides = []): array
{
    $user->refresh();

    return array_merge([
        'firstName' => (string) $user->first_name,
        'lastName' => (string) $user->last_name,
        'middleName' => (string) ($user->middle_name ?? ''),
        'dateOfBirth' => $user->date_of_birth?->format('Y-m-d') ?? '',
        'gender' => (string) $user->gender,
        'phone' => (string) ($user->phone ?? ''),
        'email' => (string) ($user->email ?? ''),
        'nationality' => $user->nationality,
        'bloodType' => (string) ($user->blood_type ?? ''),
        'address' => (string) ($user->address ?? ''),
    ], $overrides);
}

function patientProfileUrl(int $patientId): string
{
    return '/api/patient/profile/'.rawurlencode(EncryptedId::encode($patientId));
}

/**
 * @param  array<string, mixed>  $userOverrides
 * @return array{patientUser: User, patient: Patient}
 */
function patientProfileApiContext(array $userOverrides = []): array
{
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create(array_merge([
        'is_active' => true,
        'first_name' => 'Alex',
        'last_name' => 'Patient',
        'phone' => '+96170111222',
        'date_of_birth' => '1995-03-15',
        'gender' => 'male',
    ], $userOverrides));

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    return compact('patientUser', 'patient');
}

describe('patient profile API', function (): void {
    it('returns 401 for guests and 403 for a therapist', function (): void {
        $this->getJson('/api/patient/profile')->assertUnauthorized();

        $therapist = User::factory()->therapist()->create();

        $this->actingAs($therapist)->getJson('/api/patient/profile')->assertForbidden();
    });

    it('returns the signed-in patient form and hides raw ids', function (): void {
        ['patientUser' => $patientUser] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->getJson('/api/patient/profile')
            ->assertOk()
            ->assertJsonPath('data.form.firstName', 'Alex')
            ->assertJsonPath('data.form.lastName', 'Patient')
            ->assertJsonPath('data.showPassword', true)
            ->assertJsonPath('data.isGuardian', false)
            ->assertJsonPath('data.identities.0.isSelf', true)
            ->assertJsonMissingPath('data.identities.0.id')
            ->assertJsonStructure(['data' => [
                'identities' => [['patientId', 'userId', 'name', 'initials', 'isSelf']],
                'selectedPatientId',
                'selectedUserId',
                'form' => ['firstName', 'lastName', 'middleName', 'dateOfBirth', 'gender', 'phone', 'email', 'nationality', 'bloodType', 'address'],
                'isGuardian',
                'guardedName',
                'showPassword',
                'guardianLink',
                'canEndGuardianAccess',
                'remindersEnabled',
                'theme',
                'actorPhone',
                'phoneCountries',
                'nationalities',
                'bloodTypes',
            ]]);

        $encoded = $this->actingAs($patientUser)->getJson('/api/patient/profile')->json('data.selectedPatientId');

        expect($encoded)->toBeString()
            ->and(EncryptedId::decode($encoded))->toBeInt();
    });

    it('rejects a patient row the viewer cannot see', function (): void {
        ['patientUser' => $patientUser] = patientProfileApiContext();
        ['patient' => $other] = patientProfileApiContext([
            'first_name' => 'Other',
            'phone' => '+96170999888',
        ]);

        $this->actingAs($patientUser)
            ->getJson('/api/patient/profile?'.http_build_query([
                'patientId' => EncryptedId::encode((int) $other->id),
            ]))
            ->assertNotFound();
    });

    it('updates only the changed identity field', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext([
            'email' => 'keep@example.com',
        ]);

        $this->actingAs($patientUser)
            ->putJson(patientProfileUrl((int) $patient->id), patientProfileApiForm($patientUser, [
                'firstName' => 'Alexander',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('otherFieldsSaved', true)
            ->assertJsonPath('phoneTransfer', null)
            ->assertJsonPath('data.form.firstName', 'Alexander')
            ->assertJsonPath('data.form.email', 'keep@example.com');

        expect($patientUser->fresh()->first_name)->toBe('Alexander')
            ->and($patientUser->fresh()->email)->toBe('keep@example.com');
    });

    it('reports no changes when the form matches the saved identity', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->putJson(patientProfileUrl((int) $patient->id), patientProfileApiForm($patientUser))
            ->assertOk()
            ->assertJsonPath('status', 'no_changes');

        expect($patientUser->fresh()->first_name)->toBe('Alex');
    });

    it('returns the livewire field name when gender is invalid', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->putJson(patientProfileUrl((int) $patient->id), patientProfileApiForm($patientUser, [
                'gender' => 'nope',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gender']);
    });

    it('updates the password and rejects a wrong current password', function (): void {
        ['patientUser' => $patientUser] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->putJson('/api/me/password', [
                'current_password' => 'password',
                'password' => 'NewSecurePass1!',
                'password_confirmation' => 'NewSecurePass1!',
            ])
            ->assertNoContent();

        expect(Hash::check('NewSecurePass1!', (string) $patientUser->fresh()->password))->toBeTrue();

        $this->actingAs($patientUser)
            ->putJson('/api/me/password', [
                'current_password' => 'wrong-password',
                'password' => 'NewSecurePass1!',
                'password_confirmation' => 'NewSecurePass1!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);
    });

    it('toggles appointment reminders for the selected row', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->putJson(patientProfileUrl((int) $patient->id).'/reminders', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        expect($patient->fresh()->appointment_reminders_enabled)->toBeFalse();
    });

    it('saves the theme on the logged-in patient row', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->putJson('/api/patient/theme', ['theme' => 'dark'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'dark');

        expect($patient->fresh()->panel_theme)->toBe('dark');

        $this->actingAs($patientUser)
            ->putJson('/api/patient/theme', ['theme' => 'neon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme']);

        $this->actingAs($patientUser)
            ->putJson('/api/patient/theme', ['theme' => 'light'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'light');

        expect($patient->fresh()->panel_theme)->toBe('white');

        $this->actingAs($patientUser)
            ->putJson('/api/patient/theme', ['theme' => 'system'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'system');

        expect($patient->fresh()->panel_theme)->toBe('system');
    });

    it('saves a ward identity and holds the phone until transfer is confirmed', function (): void {
        $childUser = User::factory()->patient()->create([
            'is_active' => true,
            'first_name' => 'Mia',
            'last_name' => 'Child',
            'phone' => null,
            'date_of_birth' => '2014-06-01',
            'gender' => 'female',
        ]);
        $guardianUser = User::factory()->patient()->create([
            'is_active' => true,
            'phone' => '+96170111222',
        ]);
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patient = Patient::factory()->create([
            'user_id' => $childUser->id,
            'therapist_id' => $profile->user_id,
        ]);
        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        $this->actingAs($guardianUser)
            ->getJson('/api/patient/profile?'.http_build_query([
                'patientId' => EncryptedId::encode((int) $patient->id),
            ]))
            ->assertOk()
            ->assertJsonPath('data.isGuardian', true)
            ->assertJsonPath('data.showPassword', false)
            ->assertJsonPath('data.guardianLink', true);

        $this->actingAs($guardianUser)
            ->putJson(patientProfileUrl((int) $patient->id), patientProfileApiForm($childUser, [
                'firstName' => 'Miah',
                'phone' => '+96171234567',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'needs_phone_transfer')
            ->assertJsonPath('otherFieldsSaved', true)
            ->assertJsonPath('phoneTransfer.new', '+96171234567');

        expect($childUser->fresh()->first_name)->toBe('Miah')
            ->and($childUser->fresh()->phone)->toBeNull();

        $this->actingAs($guardianUser)
            ->postJson(patientProfileUrl((int) $patient->id).'/transfer-access', [
                'phone' => '+96171234567',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        expect($childUser->fresh()->phone)->toBe('+96171234567');
    });

    it('refuses transfer when the viewer is the patient', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientProfileApiContext();

        $this->actingAs($patientUser)
            ->postJson(patientProfileUrl((int) $patient->id).'/transfer-access', [
                'phone' => '+96170111222',
            ])
            ->assertForbidden();
    });
});
