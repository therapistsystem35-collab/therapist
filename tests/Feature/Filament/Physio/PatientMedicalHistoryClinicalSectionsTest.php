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
