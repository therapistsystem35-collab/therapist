<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use App\Filament\Physio\Pages\PatientsList;
use Livewire\Livewire;

it('defaults to clinic patient when neither practice setting is checked on direct create', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999001')
        ->set('addForm_firstName', 'Practice')
        ->set('addForm_lastName', 'Unset')
        ->set('addForm_isClinicPatient', false)
        ->set('addForm_isPrivatePatient', false)
        ->call('createPatientDirectly')
        ->assertHasNoErrors()
        ->assertRedirect();

    $patient = Patient::query()
        ->whereHas('user', fn ($query) => $query
            ->where('first_name', 'Practice')
            ->where('last_name', 'Unset'))
        ->first();

    expect($patient)->not->toBeNull()
        ->and($patient->is_clinic_patient)->toBeTrue()
        ->and($patient->is_private_patient)->toBeFalse();
});

it('applies practice type filter values on the patients list', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->clinicPatient()->create([
        'therapist_id' => $user->id,
    ]);
    Patient::factory()->privatePatient()->create([
        'therapist_id' => $user->id,
    ]);
    Patient::factory()->bothPracticeSettings()->create([
        'therapist_id' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('draftPracticeTypeFilter', 'clinic')
        ->call('applyFilters')
        ->assertSet('practiceTypeFilter', 'clinic')
        ->assertSuccessful();

    Livewire::test(PatientsList::class)
        ->set('draftPracticeTypeFilter', 'private')
        ->call('applyFilters')
        ->assertSet('practiceTypeFilter', 'private')
        ->assertSuccessful();

    Livewire::test(PatientsList::class)
        ->set('draftPracticeTypeFilter', 'both')
        ->call('applyFilters')
        ->assertSet('practiceTypeFilter', 'both')
        ->assertSuccessful();
});
