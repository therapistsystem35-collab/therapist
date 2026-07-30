<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCases;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

it('filters patient cases in memory and resets to page 1 on search', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);

    Injury::factory()->forPatient($patient)->create(['title' => 'Knee sprain']);
    Injury::factory()->forPatient($patient)->create(['title' => 'Shoulder impingement']);
    Injury::factory()->forPatient($patient)->create(['title' => 'Ankle sprain']);

    $this->actingAs($user);

    $encryptedPatientId = EncryptedId::encode((int) $patient->id);

    Livewire::withQueryParams([
        'patient_id' => $encryptedPatientId,
    ])
        ->test(PatientProfile::class)
        ->set('perPage', 10)
        ->set('page', 2)
        ->set('search', 'knee')
        ->assertSet('page', 1)
        ->assertSet('casesTotal', 1)
        ->assertSee('Knee sprain')
        ->assertDontSee('Shoulder impingement');
});

it('redirects the legacy cases list url to the patient profile cases section', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);

    $this->actingAs($user);

    $encryptedPatientId = EncryptedId::encode((int) $patient->id);

    Livewire::withQueryParams([
        'patient_id' => $encryptedPatientId,
    ])
        ->test(PatientCases::class)
        ->assertRedirect(
            PatientProfile::getUrl(['patient_id' => $encryptedPatientId], panel: 'physio').'#section-cases'
        );
});
