<?php

declare(strict_types=1);

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Patients;
use Livewire\Livewire;

describe('admin add patient modal — guardian capture', function (): void {
    it('requires all four guardian fields when the guardian checkbox is checked', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '2015-06-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', true)
            ->call('createPatientDirectly')
            ->assertHasErrors([
                'addForm_guardianFirstName',
                'addForm_guardianLastName',
                'addForm_guardianPhone',
                'addForm_guardianRelationship',
            ]);
    });

    it('creates a patient with guardian details when patient phone is left blank', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Assigned',
            'last_name' => 'Therapist',
        ]);
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'Child')
            ->set('addForm_dob', '2015-06-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Assigned Therapist')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170222333')
            ->set('addForm_guardianRelationship', 'mother')
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->id)
            ->whereHas('user', fn ($query) => $query
                ->where('first_name', 'Minor')
                ->where('last_name', 'Child'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and($patient->user?->phone)->toBeNull();

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();

        expect($link->relationship)->toBe('mother')
            ->and(User::query()->find($link->guardian_user_id)?->phone)->toBe('+96170222333');
    });

    it('surfaces a friendly error when neither patient phone nor guardian details are provided', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'No')
            ->set('addForm_lastName', 'Contact')
            ->set('addForm_dob', '2010-01-01')
            ->set('addForm_gender', 'female')
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_phone'])
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'No')
                    ->where('last_name', 'Contact'))
                ->exists()
        )->toBeFalse();
    });

    it('still creates a patient with phone only when guardian is not checked', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Phone',
            'last_name' => 'Therapist',
        ]);
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170444555')
            ->set('addForm_firstName', 'PhoneOnly')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '1990-05-15')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', false)
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Phone Therapist')
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->id)
            ->whereHas('user', fn ($query) => $query
                ->where('first_name', 'PhoneOnly')
                ->where('last_name', 'Patient')
                ->where('phone', '+96170444555'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
    });

    it('resetAddModal clears all guardian properties', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170111555')
            ->set('addForm_guardianRelationship', 'mother')
            ->call('resetAddModal')
            ->assertSet('addForm_hasGuardian', false)
            ->assertSet('addForm_guardianFirstName', '')
            ->assertSet('addForm_guardianLastName', '')
            ->assertSet('addForm_guardianPhone', '')
            ->assertSet('addForm_guardianRelationship', '');
    });

    it('blocks submission when guardian is checked but no therapist is selected', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $countBefore = Patient::query()->count();

        Livewire::test(Patients::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170888777')
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'NoTherapist')
            ->set('addForm_dob', '2012-03-15')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170888666')
            ->set('addForm_guardianRelationship', 'mother')
            ->call('createPatientDirectly')
            ->assertHasErrors(['addTherapistProfileId'])
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(Patient::query()->count())->toBe($countBefore)
            ->and(GuardianPatient::query()->count())->toBe(0);
    });

    it('clears guardian field values when the guardian checkbox is unchecked', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170111555')
            ->set('addForm_guardianRelationship', 'mother')
            ->set('addForm_hasGuardian', false)
            ->assertSet('addForm_guardianFirstName', '')
            ->assertSet('addForm_guardianLastName', '')
            ->assertSet('addForm_guardianPhone', '')
            ->assertSet('addForm_guardianRelationship', '');
    });
});
