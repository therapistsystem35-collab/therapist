<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Physio;

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

describe('PhysioPatientModal standalone component', function () {

    it('mounts successfully for authenticated therapist', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-patient-modal-'.uniqid().'@theralink.test',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->assertOk()
            ->assertSet('searchState', 'idle')
            ->assertSet('addForm_phone', '')
            ->assertSet('tooManyResults', false);
    });

    it('handles open-add-patient event by resetting modal state', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-patient-modal-open-'.uniqid().'@theralink.test',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        actingAs($user);

        $component = Livewire::test(PhysioPatientModal::class)
            ->set('addForm_phone', '+96170000001')
            ->set('addForm_firstName', 'Stale')
            ->set('searchState', 'results')
            ->set('tooManyResults', true);

        $component->dispatch('open-add-patient');

        expect($component->get('addForm_phone'))->toBe('')
            ->and($component->get('addForm_firstName'))->toBe('')
            ->and($component->get('searchState'))->toBe('idle')
            ->and($component->get('tooManyResults'))->toBeFalse();
    });

    it('creates a patient directly and redirects to profile', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-patient-modal-create-'.uniqid().'@theralink.test',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        actingAs($user);

        $phone = '+96170'.substr((string) random_int(1000000, 9999999), 0, 6);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', $phone)
            ->set('addForm_firstName', 'Modal')
            ->set('addForm_lastName', 'Create')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertRedirect()
            ->assertDispatched('close-add-patient-modal');

        $patientUser = User::query()
            ->where('first_name', 'Modal')
            ->where('last_name', 'Create')
            ->where('phone', $phone)
            ->first();

        expect($patientUser)->not->toBeNull();

        $patient = Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $user->id)
            ->first();

        expect($patient)->not->toBeNull();
    });

    it('rejects direct create when required identity fields are missing', function (): void {
        $user = User::factory()->therapist()->create([
            'email' => 'physio-patient-modal-guard-'.uniqid().'@theralink.test',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_firstName']);
    });
});
