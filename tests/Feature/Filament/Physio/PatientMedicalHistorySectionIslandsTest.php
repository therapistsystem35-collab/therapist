<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\PatientGeneralMedicalHistorySection;
use App\Filament\Physio\Patients\Livewire\PatientMedicationsSection;
use App\Filament\Physio\Patients\Livewire\PatientRehabilitationSection;
use App\Filament\Physio\Patients\Livewire\PatientSurgicalHistorySection;
use Livewire\Livewire;

function mhIslandsPhysioUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

function mhIslandsPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

it('mounts each medical-history section island with an encrypted patient id', function (): void {
    $therapist = mhIslandsPhysioUser();
    $patient = mhIslandsPatient($therapist);
    $encryptedPatientId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($therapist);

    Livewire::test(PatientGeneralMedicalHistorySection::class, [
        'encryptedPatientId' => $encryptedPatientId,
        'panel' => 'chronic',
    ])
        ->assertSet('panel', 'chronic')
        ->assertSet('loadedSections.chronic', true)
        ->assertOk();

    Livewire::test(PatientGeneralMedicalHistorySection::class, [
        'encryptedPatientId' => $encryptedPatientId,
        'panel' => 'allergy',
    ])
        ->assertSet('panel', 'allergy')
        ->assertSet('loadedSections.allergy', true)
        ->assertOk();

    Livewire::test(PatientRehabilitationSection::class, [
        'encryptedPatientId' => $encryptedPatientId,
        'eagerLoad' => true,
    ])
        ->assertSet('loadedSections.rehab', true)
        ->assertOk();

    Livewire::test(PatientSurgicalHistorySection::class, [
        'encryptedPatientId' => $encryptedPatientId,
        'eagerLoad' => true,
    ])
        ->assertSet('loadedSections.surgical', true)
        ->assertOk();

    Livewire::test(PatientMedicationsSection::class, [
        'encryptedPatientId' => $encryptedPatientId,
        'eagerLoad' => true,
    ])
        ->assertSet('loadedSections.medications', true)
        ->assertOk();
});
