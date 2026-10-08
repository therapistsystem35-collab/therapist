<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Livewire\Livewire;

function clinicalTabsPhysioUser(): User
{
    $profile = makeTherapistProfile();

    return User::query()->findOrFail($profile->user_id);
}

function clinicalTabsPatient(User $therapist): Patient
{
    return makePatient((int) $therapist->id);
}

function mhTabClass(string $html, string $id): string
{
    if (! preg_match('/<button\b[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>/', $html, $tag)) {
        return '';
    }

    if (! preg_match('/\bclass="([^"]*)"/', $tag[0], $class)) {
        return '';
    }

    return $class[1];
}

it('mounts only the chronic medical-history island on first paint', function (): void {
    $therapist = clinicalTabsPhysioUser();
    $patient = clinicalTabsPatient($therapist);

    $this->actingAs($therapist);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class)
        ->assertSet('loadedTabs.chronic', true)
        ->assertSet('loadedTabs.allergy', false)
        ->assertSet('loadedTabs.rehab', false)
        ->assertSet('loadedTabs.surgical', false)
        ->assertSet('loadedTabs.medications', false)
        ->assertSet('loadedTabs.documents', false)
        ->call('ensureTabMounted', 'allergy')
        ->assertSet('loadedTabs.allergy', true)
        ->assertSet('selectedTab', 'allergy')
        ->call('ensureTabMounted', 'rehab')
        ->assertSet('loadedTabs.rehab', true)
        ->assertSet('loadedSections.rehab', true)
        ->assertSet('selectedTab', 'rehab');

    $html = Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientMedicalHistory::class)
        ->call('ensureTabMounted', 'allergy')
        ->html();

    expect(mhTabClass($html, 'mh-tab-allergy'))->toContain('mh-tab--active')
        ->and(mhTabClass($html, 'mh-tab-chronic'))->not->toContain('mh-tab--active');
});

it('mounts only the subjective overview island on first paint', function (): void {
    $therapist = clinicalTabsPhysioUser();
    $patient = clinicalTabsPatient($therapist);

    $this->actingAs($therapist);

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientSubjectiveInfo::class)
        ->assertSet('loadedTabs.overview', true)
        ->assertSet('loadedTabs.clinical', false)
        ->call('loadTab', 'clinical')
        ->assertSet('loadedTabs.clinical', true);
});
