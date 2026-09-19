<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\PatientGeneralMedicalHistorySection;
use App\Filament\Physio\Patients\Livewire\PatientMedicationsSection;
use App\Filament\Physio\Patients\Livewire\PatientRehabilitationSection;
use App\Filament\Physio\Patients\Livewire\PatientSurgicalHistorySection;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use Livewire\Livewire;

function clinicalSectionsPhysioUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

function clinicalSectionsPatient(User $therapist): \App\Domains\Patients\Models\Patient
{
    return makePatient((int) $therapist->id);
}

function clinicalSectionsPage(User $therapist, \App\Domains\Patients\Models\Patient $patient): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class);
}

function clinicalChronicSection(User $therapist, \App\Domains\Patients\Models\Patient $patient): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::test(PatientGeneralMedicalHistorySection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'panel' => 'chronic',
    ]);
}

function clinicalAllergySection(User $therapist, \App\Domains\Patients\Models\Patient $patient): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::test(PatientGeneralMedicalHistorySection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'panel' => 'allergy',
    ]);
}

function clinicalRehabSection(User $therapist, \App\Domains\Patients\Models\Patient $patient, bool $eagerLoad = true): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::test(PatientRehabilitationSection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'eagerLoad' => $eagerLoad,
    ]);
}

function clinicalSurgicalSection(User $therapist, \App\Domains\Patients\Models\Patient $patient, bool $eagerLoad = true): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::test(PatientSurgicalHistorySection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'eagerLoad' => $eagerLoad,
    ]);
}

function clinicalMedicationsSection(User $therapist, \App\Domains\Patients\Models\Patient $patient, bool $eagerLoad = true): \Livewire\Features\SupportTesting\Testable
{
    test()->actingAs($therapist);

    return Livewire::test(PatientMedicationsSection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        'eagerLoad' => $eagerLoad,
    ]);
}

it('keeps section counts on the page while deferring lazy clinical collection loads', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Asthma',
    ]);
    MedicalHistory::factory()->allergy()->create([
        'user_id' => $patient->user_id,
        'allergies' => 'Peanuts',
    ]);
    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Deferred rehab',
    ]);
    SurgicalHistory::factory()->create([
        'user_id' => $patient->user_id,
        'surgery_name' => 'Deferred surgery',
    ]);
    MedicationHistory::factory()->create([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'Deferred Atenolol',
    ]);
    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'file_path' => 'patient-documents/deferred-chart.pdf',
        'file_name' => 'deferred-chart.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'category' => 'Scan',
        'uploaded_by' => $therapist->id,
    ]);

    clinicalSectionsPage($therapist, $patient)
        ->assertSet('loadedTabs.chronic', true)
        ->assertSet('loadedTabs.allergy', false)
        ->assertSet('loadedSections.rehab', false)
        ->assertSet('loadedSections.surgical', false)
        ->assertSet('loadedSections.medications', false)
        ->assertSet('loadedSections.documents', false)
        ->assertSet('rehabTotal', 1)
        ->assertSet('surgicalTotal', 1)
        ->assertCount('documents', 0)
        ->assertSee('Asthma')
        ->assertDontSee('Peanuts')
        ->assertDontSee('Deferred rehab')
        ->assertDontSee('Deferred surgery')
        ->assertDontSee('Deferred Atenolol')
        ->assertDontSee('deferred-chart.pdf');
});

it('marks lazy sections loaded on the page and dispatches load-mh-section without hydrating clinical collections', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Shoulder rehab',
    ]);

    clinicalSectionsPage($therapist, $patient)
        ->call('loadSection', 'rehab')
        ->assertSet('loadedSections.rehab', true)
        ->assertDispatched('load-mh-section', section: 'rehab');
});

it('lazy-loads rehab on the island only on first section open and skips repeat fetches', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Shoulder rehab',
    ]);

    $component = clinicalRehabSection($therapist, $patient, eagerLoad: false)
        ->assertCount('rehabRecords', 0);

    $component->dispatch('load-mh-section', section: 'rehab')
        ->assertSet('loadedSections.rehab', true)
        ->assertSee('Shoulder rehab')
        ->assertCount('rehabRecords', 1);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Late record',
    ]);

    $component->dispatch('load-mh-section', section: 'rehab')
        ->assertCount('rehabRecords', 1)
        ->assertDontSee('Late record');
});

it('lazy-loads surgical on the island only on first section open', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    SurgicalHistory::factory()->create([
        'user_id' => $patient->user_id,
        'surgery_name' => 'Knee scope',
    ]);

    clinicalSurgicalSection($therapist, $patient, eagerLoad: false)
        ->assertCount('surgicalRecords', 0)
        ->dispatch('load-mh-section', section: 'surgical')
        ->assertSet('loadedSections.surgical', true)
        ->assertSee('Knee scope')
        ->assertCount('surgicalRecords', 1);
});

it('adds a chronic condition and reloads only the chronic section', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Untouched rehab',
    ]);

    clinicalChronicSection($therapist, $patient)
        ->call('showAdd', 'chronic')
        ->set('form_chronic_disease', 'Hypertension')
        ->set('form_chronic_since', '2020-01-01')
        ->call('saveChronicCondition')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('Hypertension')
        ->assertSet('chronicTotal', 1);

    expect(MedicalHistory::query()
        ->where('user_id', $patient->user_id)
        ->whereNotNull('chronic_disease')
        ->count())->toBe(1);
});

it('adds an allergy and reloads only the allergy section', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Diabetes',
    ]);

    clinicalAllergySection($therapist, $patient)
        ->call('showAdd', 'allergy')
        ->set('form_allergies', 'Shellfish')
        ->call('saveAllergy')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('Shellfish')
        ->assertSet('allergyTotal', 1);
});

it('keeps chronic and allergy notes on separate form fields', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    clinicalChronicSection($therapist, $patient)
        ->call('showAdd', 'chronic')
        ->set('form_chronic_disease', 'Asthma')
        ->set('form_chronic_notes', 'Uses inhaler as needed')
        ->call('saveChronicCondition');

    clinicalAllergySection($therapist, $patient)
        ->call('showAdd', 'allergy')
        ->set('form_allergies', 'Penicillin')
        ->set('form_allergy_notes', 'Rash and swelling')
        ->call('saveAllergy')
        ->assertSee('Rash and swelling');

    clinicalChronicSection($therapist, $patient)
        ->assertSee('Uses inhaler as needed');

    $chronic = MedicalHistory::query()
        ->where('user_id', $patient->user_id)
        ->whereNotNull('chronic_disease')
        ->firstOrFail();
    $allergy = MedicalHistory::query()
        ->where('user_id', $patient->user_id)
        ->whereNotNull('allergies')
        ->firstOrFail();

    expect($chronic->notes)->toBe('Uses inhaler as needed')
        ->and($allergy->notes)->toBe('Rash and swelling');
});

it('adds a rehabilitation record after loading the rehab section', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    clinicalRehabSection($therapist, $patient)
        ->call('showAdd', 'rehab')
        ->set('form_condition', 'Lower back pain')
        ->set('form_treatment_type', 'Physiotherapy')
        ->call('saveRehab')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('Lower back pain')
        ->assertSet('rehabTotal', 1);

    expect(PreviousRehabilation::query()->where('user_id', $patient->user_id)->count())->toBe(1);
});

it('clears an in-progress island add when the page relays cancelAddForTabSwitch', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $chronic = clinicalChronicSection($therapist, $patient)
        ->call('showAdd', 'chronic')
        ->set('form_chronic_disease', 'Draft condition')
        ->set('form_chronic_notes', 'Unsaved draft')
        ->assertSet('showAddForm', true)
        ->assertSet('activeSection', 'chronic');

    clinicalSectionsPage($therapist, $patient)
        ->call('cancelAddForTabSwitch', 'rehab')
        ->assertSet('activeSection', 'rehab')
        ->assertDispatched('mh-cancel-add-for-tab', section: 'rehab');

    $chronic->dispatch('mh-cancel-add-for-tab', section: 'rehab')
        ->assertSet('showAddForm', false)
        ->assertSet('form_chronic_disease', null)
        ->assertSet('form_chronic_notes', null);

    clinicalRehabSection($therapist, $patient)
        ->call('showAdd', 'rehab')
        ->assertSet('showAddForm', true)
        ->assertSet('activeSection', 'rehab');

    expect(MedicalHistory::query()
        ->where('user_id', $patient->user_id)
        ->where('chronic_disease', 'Draft condition')
        ->exists())->toBeFalse();
});

it('adds a surgical record after loading the surgical section', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    clinicalSurgicalSection($therapist, $patient)
        ->call('showAdd', 'surgical')
        ->set('form_surgery_name', 'Appendectomy')
        ->set('form_surgery_date', '2019-05-10')
        ->call('saveSurgical')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('Appendectomy')
        ->assertSet('surgicalTotal', 1);

    expect(SurgicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(1);
});

it('adds and updates a medication after loading the medication section', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $component = clinicalMedicationsSection($therapist, $patient)
        ->call('showAddMedicationForm')
        ->set('medForm_name', 'Amoxicillin')
        ->set('medForm_dosage', '500mg')
        ->set('medForm_frequency', 'Three times daily')
        ->set('medForm_start_date', '2026-01-01')
        ->call('saveMedication')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('Amoxicillin')
        ->assertSet('medicationTotal', 1);

    $medication = MedicationHistory::query()
        ->where('user_id', $patient->user_id)
        ->first();

    expect($medication)->not->toBeNull()
        ->and($medication->medicationm_name)->toBe('Amoxicillin')
        ->and($medication->dosage)->toBe('500mg');

    $component->call('editMedication', $medication->id)
        ->set('medEditForm_dosage', '1000mg')
        ->call('updateMedication')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertSee('1000mg');

    expect($medication->fresh()->dosage)->toBe('1000mg');
});

it('updates and deletes a chronic condition without touching deferred rehab data', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $record = MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Old condition',
    ]);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Still deferred',
    ]);

    $component = clinicalChronicSection($therapist, $patient)
        ->call('edit', $record->id)
        ->set('editForm_chronic_disease', 'Updated condition')
        ->call('update')
        ->assertNotified()
        ->assertSee('Updated condition');

    expect($record->fresh()->chronic_disease)->toBe('Updated condition');

    $component->call('confirmDelete', $record->id)
        ->call('delete')
        ->assertNotified()
        ->assertSet('chronicTotal', 0)
        ->assertDontSee('Updated condition');
});

it('updates and deletes an allergy record', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $record = MedicalHistory::factory()->allergy()->create([
        'user_id' => $patient->user_id,
        'allergies' => 'Dust',
    ]);

    $component = clinicalAllergySection($therapist, $patient)
        ->call('edit', $record->id)
        ->set('editForm_allergies', 'Pollen')
        ->call('update')
        ->assertNotified()
        ->assertSee('Pollen');

    $component->call('confirmDelete', $record->id)
        ->call('delete')
        ->assertNotified()
        ->assertSet('allergyTotal', 0)
        ->assertDontSee('Pollen');
});

it('updates and deletes a rehabilitation record without reloading surgical data', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $record = PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Neck strain',
    ]);

    SurgicalHistory::factory()->create([
        'user_id' => $patient->user_id,
        'surgery_name' => 'Deferred surgery',
    ]);

    $component = clinicalRehabSection($therapist, $patient)
        ->call('editRehab', $record->id)
        ->set('editForm_condition', 'Neck strain — resolved')
        ->call('updateRehab')
        ->assertNotified()
        ->assertSee('Neck strain — resolved');

    expect(SurgicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(1);

    $component->call('confirmDeleteRehab', $record->id)
        ->call('deleteRehab')
        ->assertNotified()
        ->assertSet('rehabTotal', 0)
        ->assertDontSee('Neck strain — resolved');
});

it('updates and deletes a surgical record without reloading rehab data', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $record = SurgicalHistory::factory()->create([
        'user_id' => $patient->user_id,
        'surgery_name' => 'Tonsillectomy',
    ]);

    PreviousRehabilation::factory()->create([
        'user_id' => $patient->user_id,
        'condition' => 'Deferred rehab',
    ]);

    $component = clinicalSurgicalSection($therapist, $patient)
        ->call('editSurgical', $record->id)
        ->set('editForm_surgery_name', 'Tonsillectomy revised')
        ->call('updateSurgical')
        ->assertNotified()
        ->assertSee('Tonsillectomy revised');

    expect(PreviousRehabilation::query()->where('user_id', $patient->user_id)->count())->toBe(1);

    $component->call('confirmDeleteSurgical', $record->id)
        ->call('deleteSurgical')
        ->assertNotified()
        ->assertSet('surgicalTotal', 0)
        ->assertDontSee('Tonsillectomy revised');
});

it('paginates chronic conditions from the repository', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    MedicalHistory::factory()->chronic()->count(12)->create([
        'user_id' => $patient->user_id,
    ]);

    clinicalChronicSection($therapist, $patient)
        ->assertSet('chronicTotal', 12)
        ->assertCount('chronicRecords', 10)
        ->call('gotoChronicPage', 2)
        ->assertCount('chronicRecords', 2);
});

it('paginates allergies from the repository', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    MedicalHistory::factory()->allergy()->count(11)->create([
        'user_id' => $patient->user_id,
    ]);

    clinicalAllergySection($therapist, $patient)
        ->assertSet('allergyTotal', 11)
        ->assertCount('allergyRecords', 10)
        ->call('gotoAllergyPage', 2)
        ->assertCount('allergyRecords', 1);
});

it('paginates rehabilitation records after the section is loaded', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    PreviousRehabilation::factory()->count(12)->create([
        'user_id' => $patient->user_id,
    ]);

    clinicalRehabSection($therapist, $patient)
        ->assertSet('rehabTotal', 12)
        ->assertCount('rehabRecords', 10)
        ->call('gotoRehabPage', 2)
        ->assertCount('rehabRecords', 2);
});

it('paginates surgical records after the section is loaded', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    SurgicalHistory::factory()->count(12)->create([
        'user_id' => $patient->user_id,
    ]);

    clinicalSurgicalSection($therapist, $patient)
        ->assertSet('surgicalTotal', 12)
        ->assertCount('surgicalRecords', 10)
        ->call('gotoSurgicalPage', 2)
        ->assertCount('surgicalRecords', 2);
});

it('paginates medications after the section is loaded', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    MedicationHistory::factory()->count(12)->create([
        'user_id' => $patient->user_id,
    ]);

    clinicalMedicationsSection($therapist, $patient, eagerLoad: false)
        ->assertCount('medicationRecords', 0)
        ->dispatch('load-mh-section', section: 'medications')
        ->assertSet('medicationTotal', 12)
        ->assertCount('medicationRecords', 10)
        ->call('gotoMedicationPage', 2)
        ->assertCount('medicationRecords', 2);
});

it('paginates documents after the section is loaded', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    for ($i = 1; $i <= 12; $i++) {
        PatientDocument::query()->create([
            'user_id' => $patient->user_id,
            'file_path' => "patient-documents/chart-{$i}.pdf",
            'file_name' => "chart-{$i}.pdf",
            'file_type' => 'pdf',
            'file_size' => 1024,
            'formatted_file_size' => '1.00 KB',
            'category' => 'Scan',
            'uploaded_by' => $therapist->id,
        ]);
    }

    clinicalSectionsPage($therapist, $patient)
        ->assertCount('documents', 0)
        ->call('loadSection', 'documents')
        ->assertSet('documentTotal', 12)
        ->assertCount('documents', 10)
        ->call('gotoDocumentsPage', 2)
        ->assertCount('documents', 2);
});

it('keeps the correct chronic row after deleting the first of two conditions', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $first = MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'First condition to remove',
    ]);
    $second = MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => 'Second condition stays',
    ]);

    $component = clinicalChronicSection($therapist, $patient)
        ->assertSee('First condition to remove')
        ->assertSee('Second condition stays')
        ->call('confirmDelete', $first->id)
        ->call('delete')
        ->assertNotified()
        ->assertSet('chronicTotal', 1)
        ->assertDontSee('First condition to remove')
        ->assertSee('Second condition stays');

    $component->call('edit', $second->id)
        ->assertSet('editForm_chronic_disease', 'Second condition stays')
        ->assertSet('editingId', $second->id);
});

it('keeps the correct allergy row after deleting the first of two allergies', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $first = MedicalHistory::factory()->allergy()->create([
        'user_id' => $patient->user_id,
        'allergies' => 'First allergy to remove',
    ]);
    $second = MedicalHistory::factory()->allergy()->create([
        'user_id' => $patient->user_id,
        'allergies' => 'Second allergy stays',
    ]);

    $component = clinicalAllergySection($therapist, $patient)
        ->assertSee('First allergy to remove')
        ->assertSee('Second allergy stays')
        ->call('confirmDelete', $first->id)
        ->call('delete')
        ->assertNotified()
        ->assertSet('allergyTotal', 1)
        ->assertDontSee('First allergy to remove')
        ->assertSee('Second allergy stays');

    $component->call('edit', $second->id)
        ->assertSet('editForm_allergies', 'Second allergy stays')
        ->assertSet('editingId', $second->id);
});

it('keeps the correct medication row after deleting the first of two medications', function (): void {
    $therapist = clinicalSectionsPhysioUser();
    $patient = clinicalSectionsPatient($therapist);

    $first = MedicationHistory::factory()->create([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'First med to remove',
    ]);
    $second = MedicationHistory::factory()->create([
        'user_id' => $patient->user_id,
        'medicationm_name' => 'Second med stays',
    ]);

    $component = clinicalMedicationsSection($therapist, $patient)
        ->assertSee('First med to remove')
        ->assertSee('Second med stays')
        ->call('confirmDeleteMedication', $first->id)
        ->call('deleteMedication')
        ->assertNotified()
        ->assertSet('medicationTotal', 1)
        ->assertDontSee('First med to remove')
        ->assertSee('Second med stays');

    $component->call('editMedication', $second->id)
        ->assertSet('medEditForm_name', 'Second med stays')
        ->assertSet('editingMedicationId', $second->id);
});
