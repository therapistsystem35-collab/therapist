<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminPatientModal;
use App\Filament\Admin\Pages\Patients;
use Livewire\Livewire;

function confirmAdminPatientUnlink(Patient $patient, string $patientName = 'Test Patient', string $therapistName = '', int $relationshipCount = 1): void
{
    Livewire::test(AdminPatientModal::class)
        ->call(
            'openDeleteModal',
            EncryptedId::encode((int) $patient->id),
            $patientName,
            $therapistName,
            $relationshipCount,
        )
        ->set('deleteConfirmText', 'DELETE')
        ->call('confirmDelete');
}

describe('admin add patient modal — guardian capture', function (): void {
    it('requires all four guardian fields when the guardian checkbox is checked', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '2015-06-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_isClinicPatient', true)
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

        Livewire::test(AdminPatientModal::class)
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
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->user_id)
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

    it('rejects admin patient create when therapist is at patient limit', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Capped',
            'last_name' => 'Therapist',
        ]);
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $therapistUser->id,
            'max_patients' => 1,
        ]);

        Patient::factory()->create([
            'therapist_id' => $therapistUser->id,
        ]);

        $this->actingAs($admin);

        $beforeCount = Patient::query()->where('therapist_id', $therapistUser->id)->count();

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170999333')
            ->set('addForm_firstName', 'Blocked')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '2010-01-01')
            ->set('addForm_gender', 'female')
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Capped Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(Patient::query()->where('therapist_id', $therapistUser->id)->count())->toBe($beforeCount);
    });

    it('surfaces a friendly error when neither patient phone nor guardian details are provided', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'No')
            ->set('addForm_lastName', 'Contact')
            ->set('addForm_dob', '2010-01-01')
            ->set('addForm_gender', 'female')
            ->set('addForm_isClinicPatient', true)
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

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170444555')
            ->set('addForm_firstName', 'PhoneOnly')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '1990-05-15')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', false)
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Phone Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->user_id)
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

        Livewire::test(AdminPatientModal::class)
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

        Livewire::test(AdminPatientModal::class)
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
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addTherapistProfileId'])
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(Patient::query()->count())->toBe($countBefore)
            ->and(GuardianPatient::query()->count())->toBe(0);
    });

    it('blocks direct create when no therapist is selected', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $countBefore = Patient::query()->count();

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170999888')
            ->set('addForm_firstName', 'No')
            ->set('addForm_lastName', 'Therapist')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addTherapistProfileId'])
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(Patient::query()->count())->toBe($countBefore)
            ->and(User::query()->where('phone', '+96170999888')->exists())->toBeFalse();
    });

    it('clears guardian field values when the guardian checkbox is unchecked', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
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

    it('renders guardian phone with blur sync and retains server value across re-render', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $guardianPhone = '+96170999123';

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianPhone', $guardianPhone)
            ->assertSet('addForm_guardianPhone', $guardianPhone)
            ->assertSeeHtml('id="admin-ap-guardian-phone"')
            ->assertSeeHtml('data-wire-model="addForm_guardianPhone"')
            ->assertSeeHtml('data-wire-model-blur')
            ->assertSeeHtml('value="'.$guardianPhone.'"')
            ->call('$refresh')
            ->assertSet('addForm_guardianPhone', $guardianPhone)
            ->assertSeeHtml('value="'.$guardianPhone.'"');
    });

    it('rejects a duplicate email when creating a new patient directly', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        User::factory()->patient()->create([
            'email' => 'taken@example.com',
            'phone' => '+96170111001',
        ]);

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170999111')
            ->set('addForm_email', 'taken@example.com')
            ->set('addForm_firstName', 'Duplicate')
            ->set('addForm_lastName', 'Email')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_email'])
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'Duplicate')
                    ->where('last_name', 'Email'))
                ->exists()
        )->toBeFalse();
    });
});

describe('admin confirmDelete — per-relationship unlink', function (): void {
    it('unlinks one patients row without affecting a sibling relationship under another therapist', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist1 = makeTherapistProfile();
        $therapist2 = makeTherapistProfile();
        $patient1 = makePatient((int) $therapist1->user_id);
        $userId = (int) $patient1->user_id;
        $patient2Id = (int) Patient::factory()->create([
            'user_id' => $userId,
            'therapist_id' => $therapist2->user_id,
        ])->id;

        linkPatientToTherapist(
            Patient::query()->findOrFail($patient2Id),
            (int) $therapist2->user_id,
        );

        $this->actingAs($admin);

        confirmAdminPatientUnlink($patient1, 'Shared Person', 'Therapist One', 2);

        expect(Patient::find($patient1->id))->toBeNull()
            ->and(Patient::withTrashed()->find($patient1->id)?->deleted_at)->not->toBeNull();

        $patient2 = Patient::find($patient2Id);
        expect($patient2)->not->toBeNull()
            ->and($patient2->id)->toBe($patient2Id)
            ->and($patient2->deleted_at)->toBeNull()
            ->and(User::query()->find($userId))->not->toBeNull()
            ->and(User::withTrashed()->find($userId)?->deleted_at)->toBeNull();
    });

    it('soft-deletes both the patients row and orphaned users row through the Livewire path', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $userId = (int) $patient->user_id;

        $this->actingAs($admin);

        confirmAdminPatientUnlink($patient);

        expect(Patient::find($patient->id))->toBeNull()
            ->and(Patient::withTrashed()->find($patient->id)?->deleted_at)->not->toBeNull()
            ->and(User::query()->find($userId))->toBeNull()
            ->and(User::withTrashed()->find($userId)?->deleted_at)->not->toBeNull();
    });

    it('surfaces the blocked modal when relationship-scoped clinical data exists', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);

        Injury::factory()->forPatient($patient)->create();

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('openDeleteModal', EncryptedId::encode((int) $patient->id), 'Clinical Patient')
            ->set('deleteConfirmText', 'DELETE')
            ->call('confirmDelete')
            ->assertSet('showDeleteModal', false)
            ->assertSet('showBlockedModal', true)
            ->assertSet('unlinkBlockedMessage', fn (string $message): bool => str_contains($message, '1 case'));

        expect(Patient::find($patient->id))->not->toBeNull()
            ->and(Patient::withTrashed()->find($patient->id)?->deleted_at)->toBeNull();
    });
});

describe('admin patients list filters — Apply button', function (): void {
    it('applies search, therapistSearch, and accountStatusFilter together on submit', function (): void {
        $admin = User::factory()->admin()->create();

        $therapistA = User::factory()->therapist()->create([
            'first_name' => 'AlphaFilter',
            'last_name' => 'Therapist',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistA->id]);

        $therapistB = User::factory()->therapist()->create([
            'first_name' => 'BetaOther',
            'last_name' => 'Therapist',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistB->id]);

        $matchUser = User::factory()->patient()->create([
            'first_name' => 'MatchPatient',
            'last_name' => 'One',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $matchUser->id,
            'therapist_id' => $therapistA->id,
        ]);

        $wrongTherapistUser = User::factory()->patient()->create([
            'first_name' => 'MatchPatient',
            'last_name' => 'Two',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $wrongTherapistUser->id,
            'therapist_id' => $therapistB->id,
        ]);

        $disabledUser = User::factory()->patient()->create([
            'first_name' => 'MatchPatient',
            'last_name' => 'Disabled',
            'is_active' => false,
        ]);
        Patient::factory()->create([
            'user_id' => $disabledUser->id,
            'therapist_id' => $therapistA->id,
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(Patients::class)
            ->set('draftSearch', 'MatchPatient')
            ->set('draftTherapistSearch', 'AlphaFilter')
            ->set('draftAccountStatusFilter', 'active')
            ->call('applyFilters');

        $ids = collect($component->viewData('patients')->items())->pluck('id')->all();

        expect($ids)->toBe([$matchUser->id]);
    });

    it('clears all filters and resets to page one', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();

        $uniqueUser = User::factory()->patient()->create([
            'first_name' => 'ClearablePatient',
            'last_name' => 'X',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $uniqueUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        for ($i = 0; $i < 26; $i++) {
            makePatient((int) $therapist->user_id);
        }

        $this->actingAs($admin);

        Livewire::test(Patients::class)
            ->call('gotoPage', 2)
            ->assertSet('paginators.page', 2)
            ->set('draftSearch', 'ClearablePatient')
            ->set('draftTherapistSearch', 'nope')
            ->set('draftAccountStatusFilter', 'disabled')
            ->set('draftCaseStatusFilter', 'open')
            ->call('applyFilters')
            ->assertSet('paginators.page', 1)
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('therapistSearch', '')
            ->assertSet('caseStatusFilter', 'all')
            ->assertSet('accountStatusFilter', 'all')
            ->assertSet('paginators.page', 1);
    });

    it('clamps to page one when a tight filter leaves the current page empty', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = makeTherapistProfile();

        $uniqueUser = User::factory()->patient()->create([
            'first_name' => 'AdminClamp',
            'last_name' => 'Only',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $uniqueUser->id,
            'therapist_id' => $therapist->user_id,
        ]);

        for ($i = 0; $i < 26; $i++) {
            makePatient((int) $therapist->user_id);
        }

        $this->actingAs($admin);

        $component = Livewire::test(Patients::class)
            ->set('draftSearch', 'AdminClamp')
            ->call('applyFilters')
            ->call('gotoPage', 2);

        $patients = $component->viewData('patients');
        $ids = collect($patients->items())->pluck('id')->all();

        expect($patients->currentPage())->toBe(1)
            ->and($ids)->toBe([$uniqueUser->id]);
    });

    it('re-queries the full list when search and therapistSearch are cleared and applied', function (): void {
        $admin = User::factory()->admin()->create();

        $therapistA = User::factory()->therapist()->create([
            'first_name' => 'EmptyTherA',
            'last_name' => 'Doc',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistA->id]);

        $therapistB = User::factory()->therapist()->create([
            'first_name' => 'EmptyTherB',
            'last_name' => 'Doc',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistB->id]);

        $patientA = User::factory()->patient()->create([
            'first_name' => 'EmptyPatA',
            'last_name' => 'One',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $patientA->id,
            'therapist_id' => $therapistA->id,
        ]);

        $patientB = User::factory()->patient()->create([
            'first_name' => 'EmptyPatB',
            'last_name' => 'Two',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $patientB->id,
            'therapist_id' => $therapistB->id,
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(Patients::class)
            ->set('draftSearch', 'EmptyPatA')
            ->set('draftTherapistSearch', 'EmptyTherA')
            ->call('applyFilters');

        expect(collect($component->viewData('patients')->items())->pluck('id')->all())
            ->toBe([$patientA->id]);

        $component
            ->set('draftSearch', '')
            ->set('draftTherapistSearch', '')
            ->call('applyFilters');

        $ids = collect($component->viewData('patients')->items())->pluck('id')->all();

        expect($ids)->toContain($patientA->id)
            ->and($ids)->toContain($patientB->id);
    });

    it('treats empty and all as unrestricted and ANDs patient filters', function (): void {
        $admin = User::factory()->admin()->create();

        $therapistA = User::factory()->therapist()->create([
            'first_name' => 'AndTherA',
            'last_name' => 'Doc',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistA->id]);

        $therapistB = User::factory()->therapist()->create([
            'first_name' => 'AndTherB',
            'last_name' => 'Doc',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistB->id]);

        $activeA = User::factory()->patient()->create([
            'first_name' => 'AndPat',
            'last_name' => 'ActiveA',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $activeA->id,
            'therapist_id' => $therapistA->id,
        ]);

        $activeB = User::factory()->patient()->create([
            'first_name' => 'AndPat',
            'last_name' => 'ActiveB',
            'is_active' => true,
        ]);
        Patient::factory()->create([
            'user_id' => $activeB->id,
            'therapist_id' => $therapistB->id,
        ]);

        $disabledA = User::factory()->patient()->create([
            'first_name' => 'AndPat',
            'last_name' => 'DisabledA',
            'is_active' => false,
        ]);
        Patient::factory()->create([
            'user_id' => $disabledA->id,
            'therapist_id' => $therapistA->id,
        ]);

        $this->actingAs($admin);

        $defaults = Livewire::test(Patients::class)
            ->set('draftSearch', '*')
            ->set('draftTherapistSearch', '')
            ->set('draftCaseStatusFilter', 'all')
            ->set('draftAccountStatusFilter', 'all')
            ->call('applyFilters');

        $defaultIds = collect($defaults->viewData('patients')->items())->pluck('id')->all();

        expect($defaultIds)
            ->toContain($activeA->id)
            ->toContain($activeB->id)
            ->toContain($disabledA->id);

        // account=active alone (therapist empty = *) → both active patients.
        $activeOnly = Livewire::test(Patients::class)
            ->set('draftSearch', '')
            ->set('draftTherapistSearch', '')
            ->set('draftAccountStatusFilter', 'active')
            ->call('applyFilters');

        $activeIds = collect($activeOnly->viewData('patients')->items())->pluck('id')->all();

        expect($activeIds)
            ->toContain($activeA->id)
            ->toContain($activeB->id)
            ->not->toContain($disabledA->id);

        // account=active AND therapist=AndTherA → only activeA (AND).
        $anded = Livewire::test(Patients::class)
            ->set('draftSearch', '')
            ->set('draftTherapistSearch', 'AndTherA')
            ->set('draftAccountStatusFilter', 'active')
            ->call('applyFilters');

        expect(collect($anded->viewData('patients')->items())->pluck('id')->all())
            ->toBe([$activeA->id]);
    });
});

describe('admin add patient modal — search field minimum', function (): void {
    it('blocks searchPatient when no identifying fields are filled', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasErrors(['addForm_phone'])
            ->assertSet('searchState', 'idle');
    });

    it('blocks searchPatient when only middle name and gender are filled', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_middleName', 'Hassan')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasErrors(['addForm_phone'])
            ->assertSet('searchState', 'idle');
    });

    it('allows searchPatient with a single valid field', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $singleFieldCombinations = [
            ['addForm_phone' => '+96170000001'],
            ['addForm_firstName' => 'Sara'],
            ['addForm_lastName' => 'Khoury'],
            ['addForm_dob' => '1990-01-01'],
            ['addForm_email' => 'lone@example.com'],
        ];

        foreach ($singleFieldCombinations as $combination) {
            $component = Livewire::test(AdminPatientModal::class)->call('resetAddModal');

            foreach ($combination as $field => $value) {
                $component->set($field, $value);
            }

            $component->set('addForm_isClinicPatient', true);
            $component->call('searchPatient')
                ->assertHasNoErrors()
                ->assertSet('searchState', 'notfound');
        }
    });

    it('rejects phone with fewer than 4 digits as a filled search field', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        // String length ≥ 4 so Laravel min:4 passes; digit count < 4 so the
        // search gate still rejects (middle name / gender do not help).
        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '1-2-3')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasErrors(['addForm_phone'])
            ->assertSet('searchState', 'idle');
    });
});

describe('admin add patient modal — createNewPatient (notfound branch)', function (): void {
    it('creates a brand-new patient after search returns notfound', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Search',
            'last_name' => 'Therapist',
        ]);
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170111222')
            ->set('addForm_firstName', 'Nour')
            ->set('addForm_lastName', 'Saleh')
            ->set('addForm_dob', '1992-08-20')
            ->set('addForm_gender', 'female')
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Search Therapist')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertSet('searchState', 'notfound')
            ->call('createNewPatient')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->user_id)
            ->whereHas('user', fn ($query) => $query
                ->where('first_name', 'Nour')
                ->where('last_name', 'Saleh')
                ->where('phone', '+96170111222'))
            ->first();

        expect($patient)->not->toBeNull();
    });

    it('refuses to createNewPatient while searchState is still idle', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $this->actingAs($admin);

        $countBefore = Patient::query()->count();

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170111333')
            ->set('addForm_firstName', 'Skip')
            ->set('addForm_lastName', 'Guard')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Idle Guard')
            ->set('addForm_isClinicPatient', true)
            ->assertSet('searchState', 'idle')
            ->call('createNewPatient')
            ->assertHasNoErrors()
            ->assertNotDispatched('close-admin-add-patient-modal');

        expect(Patient::query()->count())->toBe($countBefore);
    });
});

describe('admin add patient modal — link existing via createNewPatient', function (): void {
    it('links an existing system user to the selected therapist after selectExistingUser', function (): void {
        $admin = User::factory()->admin()->create();
        $therapistUser = User::factory()->therapist()->create([
            'first_name' => 'Link',
            'last_name' => 'Therapist',
        ]);
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $existingUser = User::factory()->patient()->create([
            'first_name' => 'Existing',
            'last_name' => 'Patient',
            'phone' => '+96170111444',
            'date_of_birth' => '1988-03-15',
            'gender' => 'male',
        ]);

        $this->actingAs($admin);

        Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170111444')
            ->set('addForm_firstName', 'Existing')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertSet('searchState', 'results')
            ->call('selectExistingUser', (int) $existingUser->id)
            ->assertSet('addExistingUserId', (int) $existingUser->id)
            ->assertSet('addExistingSelected', true)
            ->call('selectAddTherapist', (int) $therapistProfile->id, 'Link Therapist')
            ->call('createNewPatient')
            ->assertHasNoErrors()
            ->assertDispatched('close-admin-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->user_id)
            ->where('user_id', $existingUser->id)
            ->first();

        expect($patient)->not->toBeNull()
            ->and(User::query()->where('phone', '+96170111444')->count())->toBe(1);
    });
});
