<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Filament\Admin\Livewire\AdminPatientModal;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Livewire\Livewire;

function lebanonPhonePanelTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

describe('Lebanon 7-or-8-digit phone validation across panels', function (): void {
    it('accepts a lebanon number with exactly 8 digits on admin add-patient create', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = lebanonPhonePanelTherapist();
        $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170111222')
            ->set('addForm_firstName', 'Valid')
            ->set('addForm_lastName', 'Lebanon')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $profile->id, 'Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        expect(
            Patient::query()
                ->where('therapist_id', $therapist->id)
                ->whereHas('user', fn ($q) => $q->where('phone', '+96170111222'))
                ->exists()
        )->toBeTrue();
    });

    it('pads a 7-digit local number on admin add-patient search and create', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = lebanonPhonePanelTherapist();
        $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '3123456')
            ->set('addForm_firstName', 'Padded')
            ->set('addForm_lastName', 'Search')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('addForm_phone', '03123456');

        $component
            ->set('addForm_lastName', 'Create')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $profile->id, 'Therapist')
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        expect(
            Patient::query()
                ->where('therapist_id', $therapist->id)
                ->whereHas('user', fn ($q) => $q->where('phone', '03123456'))
                ->exists()
        )->toBeTrue();
    });

    it('accepts a lebanon 03 number with 7 digits on admin add-patient create', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = lebanonPhonePanelTherapist();
        $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+9613720545')
            ->set('addForm_firstName', 'Zero')
            ->set('addForm_lastName', 'Three')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $profile->id, 'Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        expect(
            Patient::query()
                ->where('therapist_id', $therapist->id)
                ->whereHas('user', fn ($q) => $q->where('phone', '+9613720545'))
                ->exists()
        )->toBeTrue();
    });

    it('rejects lebanon numbers with 6 or 9 digits on admin add-patient create', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = lebanonPhonePanelTherapist();
        $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();

        $this->actingAs($admin);

        foreach (['+961372054', '+961701112222'] as $phone) {
            Livewire::test(AdminPatientModal::class)
                ->call('resetAddModal')
                ->set('addForm_phone', $phone)
                ->set('addForm_firstName', 'Bad')
                ->set('addForm_lastName', 'Length')
                ->set('addForm_dob', '1990-01-01')
                ->set('addForm_gender', 'female')
                ->call('selectAddTherapist', (int) $profile->id, 'Therapist')
                ->set('addForm_isClinicPatient', true)
                ->call('createPatientDirectly')
                ->assertHasErrors(['addForm_phone'])
                ->assertNotDispatched('close-admin-add-patient-modal');
        }
    });

    it('accepts a non-lebanon e164 number on admin add-patient create', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = lebanonPhonePanelTherapist();
        $profile = TherapistProfile::query()->where('user_id', $therapist->id)->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+12025551234')
            ->set('addForm_firstName', 'Us')
            ->set('addForm_lastName', 'Number')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $profile->id, 'Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');
    });

    it('enforces lebanon 8 digits on physio patient profile phone', function (): void {
        $therapist = lebanonPhonePanelTherapist();
        $patient = makePatient((int) $therapist->id);
        $patient->user->forceFill(['phone' => null, 'account_claimed_at' => null])->save();

        $this->actingAs($therapist);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_phone', '+961372054')
            ->call('savePortalIdentity')
            ->assertHasErrors(['profileForm.phone']);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_phone', '+96170111222')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($patient->user->fresh()->phone)->toBe('+96170111222');

        // Non-Lebanon E.164 on a non-locked contact field (portal identity phone locks once set).
        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_family_tel', '+447911123456')
            ->call('savePatientContact')
            ->assertHasNoErrors();

        expect($patient->fresh()->family_tel)->toBe('+447911123456');

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_family_tel', '+961701112222')
            ->call('savePatientContact')
            ->assertHasErrors(['profileForm.family_tel']);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_family_tel', '3123456')
            ->call('savePatientContact')
            ->assertHasNoErrors()
            ->assertSet('profileForm_family_tel', '03123456');

        expect($patient->fresh()->family_tel)->toBe('03123456');
    });

    it('enforces lebanon 8 digits on patient portal profile phone', function (): void {
        $therapist = lebanonPhonePanelTherapist();
        $patientUser = User::factory()->patient()->create([
            'is_active' => true,
            'first_name' => 'Portal',
            'last_name' => 'Patient',
            'phone' => '+96170111222',
            'date_of_birth' => '1995-03-15',
            'gender' => 'male',
        ]);
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapist->id,
        ]);
        $url = '/api/patient/profile/'.rawurlencode(EncryptedId::encode((int) $patient->id));
        $form = fn (string $phone): array => [
            'firstName' => 'Portal',
            'lastName' => 'Patient',
            'middleName' => '',
            'dateOfBirth' => '1995-03-15',
            'gender' => 'male',
            'phone' => $phone,
            'email' => (string) ($patientUser->email ?? ''),
            'nationality' => $patientUser->nationality,
            'bloodType' => '',
            'address' => '',
        ];

        $this->actingAs($patientUser)
            ->putJson($url, $form('+961372054'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        $this->putJson($url, $form('+96170111222'))->assertOk();

        expect($patientUser->fresh()->phone)->toBe('+96170111222');

        $this->putJson($url, $form('+12025551234'))->assertOk();

        expect($patientUser->fresh()->phone)->toBe('+12025551234')
            ->and(PhoneNumberRules::lebanonMessage())->toBe('Lebanese phone numbers must have 7 or 8 digits after +961.');
    });
});
