<?php

declare(strict_types=1);

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Profile;
use Livewire\Livewire;

function profilePatientContext(array $userOverrides = []): array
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

    return compact('patientUser', 'patient', 'profile');
}

describe('Profile page access', function (): void {
    it('aborts mount for non-patient users', function (): void {
        $therapist = User::factory()->therapist()->create();

        $this->actingAs($therapist);

        Livewire::test(Profile::class)
            ->assertForbidden();
    });

    it('loads the profile form for an authenticated patient', function (): void {
        ['patientUser' => $patientUser] = profilePatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->assertSet('firstName', 'Alex')
            ->assertSet('lastName', 'Patient')
            ->assertSee('Identity & Contact');
    });

    it('renders the profile phone input in blur sync mode', function (): void {
        ['patientUser' => $patientUser] = profilePatientContext();

        $this->actingAs($patientUser);

        $this->get('/patient-dashboard/profile')
            ->assertSuccessful()
            ->assertSee('id="profile-phone"', false)
            ->assertSee('data-wire-model-blur', false);
    });
});

describe('Profile save', function (): void {
    it('updates the users row and writes audit logs for changed fields only', function (): void {
        ['patientUser' => $patientUser] = profilePatientContext([
            'email' => 'keep@example.com',
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->set('firstName', 'Alexander')
            ->call('saveProfile')
            ->assertHasNoErrors();

        expect($patientUser->fresh()->first_name)->toBe('Alexander')
            ->and($patientUser->fresh()->email)->toBe('keep@example.com');

        $logs = AuditLog::query()
            ->where('action', 'patient.identity_field_updated')
            ->where('entity_id', $patientUser->id)
            ->get();

        expect($logs)->toHaveCount(1)
            ->and($logs[0]->old_values['field'])->toBe('first_name');
    });

    it('updates nationality, blood type, and address on the patients row', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = profilePatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->set('nationality', 'French')
            ->set('bloodType', 'A+')
            ->set('address', 'Tripoli, Mina District, Corniche St')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $patientUser->refresh();

        expect($patientUser->nationality)->toBe('French')
            ->and($patientUser->blood_type)->toBe('A+')
            ->and($patientUser->address)->toBe('Tripoli, Mina District, Corniche St');

        $log = AuditLog::query()
            ->where('action', 'patient.identity_field_updated')
            ->where('entity_id', $patientUser->id)
            ->where('new_values->field', 'address')
            ->first();

        expect($log)->not->toBeNull();
    });

    it('reflects saved middle name in the form immediately after profile save', function (): void {
        ['patientUser' => $patientUser] = profilePatientContext();
        $patientUser->update(['middle_name' => null]);

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->set('middleName', 'ali')
            ->call('saveProfile')
            ->assertHasNoErrors()
            ->assertSet('middleName', 'Ali');
    });

    it('loads portal contact fields from the users row', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $patientUser = User::factory()->patient()->create([
            'is_active' => true,
            'first_name' => 'Sarah',
            'last_name' => 'Demo',
            'phone' => '+96170111222',
            'date_of_birth' => '1992-06-15',
            'gender' => 'female',
            'nationality' => 'L',
            'blood_type' => 'A+',
            'address' => 'Tripoli, therapist filled',
        ]);

        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->user_id,
        ]);

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->assertSet('nationality', 'Lebanese')
            ->assertSet('bloodType', 'A+')
            ->assertSet('address', 'Tripoli, therapist filled');
    });

    it('allows a guardian to save a linked child identity', function (): void {
        $childUser = User::factory()->patient()->create([
            'is_active' => true,
            'first_name' => 'Mia',
            'last_name' => 'Child',
            'phone' => '+96170333444',
            'date_of_birth' => '2014-06-01',
            'gender' => 'female',
        ]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);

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

        $this->actingAs($guardianUser);

        Livewire::test(Profile::class)
            ->assertSee('Editing: Mia Child')
            ->set('firstName', 'Miah')
            ->call('saveProfile')
            ->assertHasNoErrors();

        expect($childUser->fresh()->first_name)->toBe('Miah');
    });

    it('allows a guardian to save a child profile without a phone number', function (): void {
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

        $this->actingAs($guardianUser);

        Livewire::test(Profile::class)
            ->set('phone', '+961')
            ->set('firstName', 'Miah')
            ->call('saveProfile')
            ->assertHasNoErrors();

        expect($childUser->fresh())
            ->first_name->toBe('Miah')
            ->phone->toBeNull();
    });
});

describe('Profile guardian phone transfer', function (): void {
    it('saves non-phone identity fields while deferring a phone transfer to confirmation', function (): void {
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

        $this->actingAs($guardianUser);

        Livewire::test(Profile::class)
            ->set('firstName', 'Miah')
            ->set('phone', '+96171234567')
            ->call('saveProfile')
            ->assertSet('showPhoneTransferConfirmModal', true);

        $childUser->refresh();

        expect($childUser->first_name)->toBe('Miah')
            ->and($childUser->phone)->toBeNull();
    });
});

describe('Profile password section', function (): void {
    it('shows change password for the authenticated patient', function (): void {
        ['patientUser' => $patientUser] = profilePatientContext();

        $this->actingAs($patientUser);

        Livewire::test(Profile::class)
            ->assertSee('Change Password')
            ->set('currentPassword', 'password')
            ->set('newPassword', 'NewSecurePass1!')
            ->set('newPasswordConfirmation', 'NewSecurePass1!')
            ->call('savePassword')
            ->assertHasNoErrors();
    });

    it('hides change password when a guardian is editing a child profile', function (): void {
        $childUser = User::factory()->patient()->create([
            'is_active' => true,
            'first_name' => 'Mia',
            'phone' => '+96170333444',
            'date_of_birth' => '2014-06-01',
            'gender' => 'female',
        ]);
        $guardianUser = User::factory()->patient()->create(['is_active' => true]);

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

        $this->actingAs($guardianUser);

        Livewire::test(Profile::class)
            ->assertDontSee('Change Password');
    });
});

describe('Profile identity selector', function (): void {
    it('shows the selector when multiple distinct identities are visible', function (): void {
        $guardianUser = User::factory()->patient()->create(['is_active' => true, 'first_name' => 'Parent']);
        $childUser = User::factory()->patient()->create(['is_active' => true, 'first_name' => 'Child']);

        $therapistUser = User::factory()->therapist()->create();
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        Patient::factory()->create([
            'user_id' => $guardianUser->id,
            'therapist_id' => $profile->user_id,
        ]);

        $childPatient = Patient::factory()->create([
            'user_id' => $childUser->id,
            'therapist_id' => $profile->user_id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $childPatient->id,
        ]);

        $this->actingAs($guardianUser);

        Livewire::test(Profile::class)
            ->assertSee('Whose profile are you editing?')
            ->assertSee('Your account')
            ->assertSee('Managed profile');
    });
});
