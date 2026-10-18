<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Livewire\Livewire;

function subjectiveIslandsPhysioUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

function subjectiveIslandsPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

it('mounts subjective overview and clinical intake section islands', function (): void {
    $therapist = subjectiveIslandsPhysioUser();
    $patient = subjectiveIslandsPatient($therapist);
    $encryptedPatientId = EncryptedId::encode((int) $patient->id);

    $this->actingAs($therapist);

    Livewire::test(SubjectiveOverviewSection::class, [
        'encryptedPatientId' => $encryptedPatientId,
    ])
        ->assertSet('patientId', (int) $patient->id)
        ->assertOk();

    $clinicalHtml = Livewire::test(SubjectiveClinicalIntakeSection::class, [
        'encryptedPatientId' => $encryptedPatientId,
    ])
        ->assertSet('patientId', (int) $patient->id)
        ->assertOk()
        ->html();

    $clinicalRoot = ltrim($clinicalHtml);
    $firstTagEnd = strpos($clinicalRoot, '>');
    $firstTag = $firstTagEnd === false ? '' : substr($clinicalRoot, 0, $firstTagEnd);

    expect($firstTag)->toContain('wire:id=')
        ->and(strpos($clinicalRoot, 'id="so-work-phone"'))->toBeGreaterThan($firstTagEnd);
});
