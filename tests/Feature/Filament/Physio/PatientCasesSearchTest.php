<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCases;
use Livewire\Livewire;

it('filters patient cases in memory and resets to page 1 on search', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);

    Injury::factory()->forPatient($patient)->create(['title' => 'Knee sprain']);
    Injury::factory()->forPatient($patient)->create(['title' => 'Shoulder impingement']);
    Injury::factory()->forPatient($patient)->create(['title' => 'Ankle sprain']);

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
    ])
        ->test(PatientCases::class)
        ->set('perPage', 10)
        ->set('page', 2)
        ->set('search', 'knee')
        ->assertSet('page', 1)
        ->assertSet('casesTotal', 1)
        ->assertSee('Knee sprain')
        ->assertDontSee('Shoulder impingement');
});
