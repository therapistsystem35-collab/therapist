<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

it('allows a physio therapist to mount the patients list page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSuccessful()
        ->assertSet('search', '');
});

it('creates a patient from the patients list page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('createForm.first_name', 'Rana')
        ->set('createForm.middle_name', '')
        ->set('createForm.last_name', 'Haddad')
        ->set('createForm.date_of_birth', '1991-04-12')
        ->set('createForm.gender', 'female')
        ->set('createForm.phone', '+96170123456')
        ->call('createPatient')
        ->assertHasNoErrors()
        ->assertRedirect();

    $patient = Patient::query()
        ->whereHas('user', function ($query): void {
            $query->where('first_name', 'Rana')->where('last_name', 'Haddad');
        })
        ->with('user')
        ->first();

    expect($patient)->not->toBeNull()
        ->and($patient->phone)->toBe('+96170123456');
});

it('does not create a patient when validation fails on the list page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('createForm.first_name', '')
        ->set('createForm.last_name', 'Invalid')
        ->set('createForm.date_of_birth', '1991-04-12')
        ->set('createForm.gender', 'female')
        ->set('createForm.phone', '+96170123456')
        ->call('createPatient')
        ->assertHasErrors(['createForm.first_name']);

    expect(
        Patient::query()
            ->whereHas('user', fn ($query) => $query->where('last_name', 'Invalid'))
            ->exists()
    )->toBeFalse();
});

it('lists only patients linked to the authenticated therapist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $owned = makePatient((int) $user->id);
    makePatient((int) $other->id);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSet('patients', function ($patients) use ($owned): bool {
            $ids = collect($patients)->pluck('id')->all();

            return in_array($owned->id, $ids, true) && count($ids) === 1;
        });
});

it('forbids admins from opening the physio patients list page', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test(PatientsList::class)->assertForbidden();
});

it('forbids guests from opening the physio patients list page', function (): void {
    $this->get(PatientsList::getUrl(panel: 'physio'))->assertRedirect();
});

it('redirects to patient profile after creating a patient', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->set('createForm.first_name', 'Redirect')
        ->set('createForm.middle_name', '')
        ->set('createForm.last_name', 'Patient')
        ->set('createForm.date_of_birth', '1988-01-01')
        ->set('createForm.gender', 'male')
        ->set('createForm.phone', '+96170999888')
        ->call('createPatient')
        ->assertHasNoErrors();

    $patient = Patient::query()
        ->whereHas('user', fn ($query) => $query->where('first_name', 'Redirect'))
        ->first();
    expect($patient)->not->toBeNull();

    $component->assertRedirect();

    $redirectUrl = $component->effects['redirect'] ?? '';
    expect($redirectUrl)->toContain('/physio-dashboard/patients/profile')
        ->and($redirectUrl)->toContain('patient_id=');
});
