<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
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

it('blocks searchPatient when no identifying fields are filled', function (): void {
    // Empty submission must surface the field-count error against
    // addForm_phone (the first field in the modal layout, so the
    // therapist's eye lands on it) and must not flip searchState
    // off 'idle'.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasErrors(['addForm_phone'])
        ->assertSet('searchState', 'idle');
});

it('allows searchPatient with phone number alone', function (): void {
    // Phone is unique, so a single well-formed phone is sufficient
    // to search without requiring a second field.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000001')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'notfound');
});

it('finds a system user by name alone when phone is left blank', function (): void {
    // The headline UX change of this fix: a therapist with only a
    // name and DOB on a referral note can now find the patient
    // without forcing them to fabricate a phone first. The candidate
    // must still be a system patient (whereHas('patient')), match the
    // first+last name case-insensitively, and resolve to a 'results'
    // card carrying the matched users.id (encrypted).
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $existing = User::factory()->patient()->create([
        'first_name' => 'Mariam',
        'last_name' => 'Khoury',
        'date_of_birth' => '1987-09-04',
        'phone' => '+96181000123',
    ]);
    Patient::factory()->create([
        'user_id' => $existing->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'mariam')
        ->set('addForm_lastName', 'khoury')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(1)
        ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id)
        ->and($results[0]['already_mine'])->toBeFalse();
});

it('transitions searchState to notfound when no user matches the phone', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000000')
        // Field-count bumper: the guard needs >= 2 identifying fields.
        // The bumper email is intentionally longer than any factory
        // default (faker uses example.com, example.net, example.org -
        // never the literal "tiebreaker@example.com" string), so the
        // unidirectional substring match in searchPatient() cannot
        // produce a false positive against a real patient row.
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'notfound')
        ->assertSet('searchResults', [])
        ->assertSet('tooManyResults', false);
});

it('returns a result card with already_mine=false when the matched user belongs to a different therapist', function (): void {
    // The matched user is a patient in the system but belongs to a
    // different therapist. The result card must carry already_mine
    // = false so the blade renders the "Add" button rather than the
    // "OK Your patient" badge.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $sharedUser = User::factory()->patient()->create([
        'first_name' => 'Shared',
        'last_name' => 'User',
        'phone' => '+96181555111',
    ]);

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96181555111')
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(1)
        ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $sharedUser->id)
        ->and($results[0]['already_mine'])->toBeFalse();
});

it('returns a result card with already_mine=true when the matched user is already this therapist patient', function (): void {
    // The old 'mine' state collapsed into a per-card flag. The blade
    // shows the "OK Your patient" badge instead of an Add button and
    // the action route is closed at the markup level (the wire:click
    // is simply not rendered for that branch).
    $therapistUser = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => '+96181555333',
    ]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($therapistUser);

    $component = Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96181555333')
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(1)
        ->and($results[0]['already_mine'])->toBeTrue();
});

it('links an existing system user to this therapist via addExistingPatient', function (): void {
    // End-to-end coverage of the "results -> Add to my patients"
    // branch. The encrypted user id now travels as a method argument
    // rather than through component state, which is what the per-row
    // wire:click in the blade sends. No uniqueness logic runs on the
    // linking path - that is the service layer's job and is covered
    // by PatientLinkExistingUserTest.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    $therapistBProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $sharedUser = User::factory()->patient()->create([
        'first_name' => 'Shared',
        'last_name' => 'User',
        'email' => 'shared.user@example.com',
        'phone' => '+96181555222',
        'date_of_birth' => '1990-06-15',
        'gender' => 'female',
    ]);

    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96181555222')
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertSet('searchState', 'results');

    $encryptedId = $component->get('searchResults')[0]['encrypted_user_id'];

    $component->call('addExistingPatient', $encryptedId)
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(
        Patient::query()
            ->where('user_id', $sharedUser->id)
            ->where('therapist_id', $therapistBProfile->user_id)
            ->exists()
    )->toBeTrue();

    expect(User::query()->where('email', 'shared.user@example.com')->count())->toBe(1);
});

it('rejects a tampered encrypted user id passed to addExistingPatient', function (): void {
    // The previous flow relied on a server-side state guard
    // (searchState === 'found') to block stray clicks. The
    // multi-result flow drops that guard because the wire:click
    // carries its own target - but the target is signed via
    // EncryptedId so a forged or garbage value must abort cleanly
    // and create nothing.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $component = Livewire::test(PhysioPatientModal::class)->call('openAddModal');

    try {
        $component->set('addForm_isClinicPatient', true);
        $component->call('addExistingPatient', 'not-a-real-ciphertext');
    } catch (\Throwable) {
        // EncryptedId::decode aborts on decrypt failure; either an
        // HttpException bubbles or Livewire intercepts as a render
        // error. Both outcomes are acceptable - what matters is that
        // NO patients row is written.
    }

    expect(Patient::query()->count())->toBe(0);
});

it('creates a brand-new patient from the notfound branch', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170123456')
        ->set('addForm_firstName', 'Rana')
        ->set('addForm_lastName', 'Haddad')
        ->set('addForm_dob', '1991-04-12')
        ->set('addForm_gender', 'female')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertSet('searchState', 'notfound')
        ->call('createNewPatient')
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

it('rejects direct patient create when therapist is at patient limit', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_patients' => 1,
    ]);

    Patient::factory()->create([
        'therapist_id' => $user->id,
    ]);

    $this->actingAs($user);

    $beforeCount = Patient::query()->where('therapist_id', $user->id)->count();

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999222')
        ->set('addForm_firstName', 'Blocked')
        ->set('addForm_lastName', 'Patient')
        ->set('addForm_dob', '1990-01-01')
        ->set('addForm_gender', 'male')
        ->set('addForm_isClinicPatient', true)
        ->call('createPatientDirectly')
        ->assertNotDispatched('close-add-patient-modal');

    expect(Patient::query()->where('therapist_id', $user->id)->count())->toBe($beforeCount);
});

describe('add patient modal - guardian capture', function (): void {
    it('requires all four guardian fields when the guardian checkbox is checked', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'Patient')
            ->set('addForm_dob', '2015-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors([
                'addForm_guardianFirstName',
                'addForm_guardianLastName',
                'addForm_guardianPhone',
                'addForm_guardianRelationship',
            ]);
    });

    it('creates a patient with guardian details when patient phone is left blank', function (): void {
        $user = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'Minor')
            ->set('addForm_lastName', 'Child')
            ->set('addForm_dob', '2015-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170111555')
            ->set('addForm_guardianRelationship', 'mother')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertRedirect()
            ->assertDispatched('close-add-patient-modal');

        $patient = Patient::query()
            ->where('therapist_id', $therapistProfile->user_id)
            ->whereHas('user', fn ($query) => $query
                ->where('first_name', 'Minor')
                ->where('last_name', 'Child'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and($patient->user?->phone)->toBeNull();

        $link = GuardianPatient::query()->where('patient_id', $patient->id)->sole();

        expect($link->relationship)->toBe('mother')
            ->and(User::query()->find($link->guardian_user_id)?->phone)->toBe('+96170111555');
    });

    it('surfaces a friendly error when neither patient phone nor guardian details are provided', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'No')
            ->set('addForm_lastName', 'Contact')
            ->set('addForm_dob', '2015-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_phone'])
            ->assertNotDispatched('close-add-patient-modal');

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'No')
                    ->where('last_name', 'Contact'))
                ->exists()
        )->toBeFalse();
    });

});
