<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('allows a physio therapist to mount the patients list page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSuccessful()
        ->assertSet('search', '')
        ->assertSet('searchState', 'idle');
});

it('opens the add patient modal in a clean idle state', function (): void {
    // Modal visibility is now owned by Alpine; the Livewire methods
    // only reset state. Open must reset every modal field, idle the
    // search state, and wipe any previous error bag - otherwise
    // stale values bleed across consecutive opens and the next user
    // sees the prior search's name/phone/result list.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('addForm_phone', '+96170000000')
        ->set('searchState', 'results')
        ->set('tooManyResults', true)
        ->call('openAddModal')
        ->assertSet('addForm_phone', '')
        ->assertSet('searchState', 'idle')
        ->assertSet('searchResults', [])
        ->assertSet('tooManyResults', false);
});

it('closes the add patient modal and wipes form state', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000000')
        ->set('addForm_firstName', 'Test')
        ->call('closeAddModal')
        ->assertSet('addForm_phone', '')
        ->assertSet('addForm_firstName', '')
        ->assertSet('searchState', 'idle')
        ->assertDispatched('close-add-patient-modal');
});

it('blocks searchPatient when no identifying fields are filled', function (): void {
    // Empty submission must surface the field-count error against
    // addForm_phone (the first field in the modal layout, so the
    // therapist's eye lands on it) and must not flip searchState
    // off 'idle'.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasErrors(['addForm_phone'])
        ->assertSet('searchState', 'idle');
});

it('blocks searchPatient when only one non-phone identifying field is filled', function (): void {
    // Phone alone is now allowed (unique system-wide).
    // Every other single-field submission is still rejected because
    // name, DOB, or email alone fans out too broadly.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $singleFieldCombinations = [
        ['addForm_firstName' => 'Sara'],
        ['addForm_lastName' => 'Khoury'],
        ['addForm_dob' => '1990-01-01'],
        ['addForm_email' => 'lone@example.com'],
    ];

    foreach ($singleFieldCombinations as $combination) {
        $component = Livewire::test(PatientsList::class)->call('openAddModal');

        foreach ($combination as $field => $value) {
            $component->set($field, $value);
        }

        $component->set('addForm_isClinicPatient', true);
        $component->call('searchPatient')
            ->assertHasErrors(['addForm_phone'])
            ->assertSet('searchState', 'idle');
    }
});

it('allows searchPatient with phone number alone', function (): void {
    // Phone is unique, so a single well-formed phone is sufficient
    // to search without requiring a second field.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000001')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'notfound');
});

it('does not count middle name or gender toward the at-least-2-fields guard', function (): void {
    // Middle name and gender are NOT identifying enough on their own
    // to be eligible - a clinic can have many "Mohamed" middle names
    // and only two gender values. Letting them count would let the
    // therapist clear the guard by filling fields that give the
    // search engine nothing to match on.
    // No phone is set here: phone alone now passes (it's unique), so
    // including one would mask whether middle/gender are the cause.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_middleName', 'Hassan')
        ->set('addForm_gender', 'male')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasErrors(['addForm_phone'])
        ->assertSet('searchState', 'idle');
});

it('treats a phone with fewer than 4 digits as not counted toward the field total', function (): void {
    // The digit threshold inside the field-counter mirrors the one
    // inside the search pass: a 3-digit substring would match almost
    // every stored number, so it does not count toward "phone is
    // filled". Combined with a single non-empty name field this
    // submission still totals one eligible field and must fail.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+961')
        ->set('addForm_firstName', 'Sara')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasErrors(['addForm_phone'])
        ->assertSet('searchState', 'idle');
});

it('passes the at-least-2-fields guard with two non-name fields', function (): void {
    // The rule is "any 2 of phone/first/last/dob/email" - it is NOT
    // limited to phone-or-name. Two non-name fields must let the
    // search RUN; the search itself may still return notfound
    // (neither pass has match material from DOB+email alone), but
    // the GUARD does not block. Two coverage shapes: phone+email and
    // dob+email, exercising the non-name eligible fields.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000000')
        ->set('addForm_email', 'somebody@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'notfound');

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_dob', '1990-01-01')
        ->set('addForm_email', 'somebody@example.com')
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

    $component = Livewire::test(PatientsList::class)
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

it('disambiguates two same-name patients via DOB when phone is blank', function (): void {
    // When two patients legitimately share a name the DOB tiebreaker
    // scores the matching row higher (+2 from name + +2 from DOB)
    // than the non-matching row (+2 from name only), so the right
    // patient surfaces FIRST in the scored results list. Both rows
    // still appear - the therapist sees the full ambiguity and the
    // top card is the one they intended to link.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $younger = User::factory()->patient()->create([
        'first_name' => 'Karim',
        'last_name' => 'Saad',
        'date_of_birth' => '1995-02-14',
        'phone' => '+96181111000',
    ]);
    Patient::factory()->create([
        'user_id' => $younger->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $older = User::factory()->patient()->create([
        'first_name' => 'Karim',
        'last_name' => 'Saad',
        'date_of_birth' => '1972-11-30',
        'phone' => '+96181111999',
    ]);
    Patient::factory()->create([
        'user_id' => $older->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'Karim')
        ->set('addForm_lastName', 'Saad')
        ->set('addForm_dob', '1972-11-30')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(2)
        ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $older->id);
});

it('transitions searchState to notfound when no user matches the phone', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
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

it('matches the stored phone when the therapist types a different formatting', function (): void {
    // Regression coverage for the "No patient found" bug that the
    // partial-match fix was created to address. The stored phone is
    // "+96130521489" (canonical E.164). Every entry below is the same
    // number with the kind of formatting therapists actually type:
    // spaces, leading-00 country code, dashes, partial trailing
    // digits. All MUST resolve to the same users row via normalised
    // digit-substring comparison; any one of them silently returning
    // "notfound" is the regression we want to fail loudly on.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $sharedUser = User::factory()->patient()->create([
        'first_name' => 'Sami',
        'last_name' => 'Habibi',
        'phone' => '+96130521489',
    ]);
    Patient::factory()->create([
        'user_id' => $sharedUser->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $variants = [
        '+96130521489',     // exact stored value
        '+961 30 521 489',  // spaced
        '0096130521489',    // leading 00 country code
        '961-30-521-489',   // dashed, no leading +
    ];

    foreach ($variants as $input) {
        $component = Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->set('addForm_phone', $input)
            // Field-count bumper for the >= 2 fields guard. The
            // bumper email is longer than any factory-generated email
            // and the email match is unidirectional substring (stored
            // >= search), so it cannot resolve to any patient row and
            // therefore cannot mask a phone-formatting regression.
            ->set('addForm_email', 'tiebreaker@example.com')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient');

        $component->assertHasNoErrors();

        expect($component->get('searchState'))
            ->toBe('results', "Search variant '{$input}' should match stored '+96130521489' but resolved to ".$component->get('searchState'));

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1, "Search variant '{$input}' must return exactly one match for the only seeded patient")
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $sharedUser->id);
    }
});

it('exposes the matched user date of birth on the result card payload', function (): void {
    // The result card shows DOB so the therapist can disambiguate
    // two patients who share a name. The payload must therefore carry
    // a pre-formatted "M d, Y" string (not a Carbon instance - the
    // blade does not call ->format on it).
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $otherTherapistUser = User::factory()->therapist()->create();
    $otherTherapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Dob',
        'last_name' => 'Patient',
        'phone' => '+96181000777',
        'date_of_birth' => '1985-03-22',
    ]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $otherTherapistProfile->user_id,
    ]);

    $this->actingAs($therapistUser);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96181000777')
        // Field-count bumper for the >= 2 fields guard. Email is
        // queried, but the unidirectional substring rule and
        // factory-generated emails together guarantee no false hit.
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertSet('searchState', 'results')
        ->assertSet('searchResults.0.dob', 'Mar 22, 1985');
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

    $component = Livewire::test(PatientsList::class)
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

    $component = Livewire::test(PatientsList::class)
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

it('still matches by name + DOB even when the supplied phone matches nothing', function (): void {
    // Multi-criterion search: a wrong phone does NOT veto matches
    // from other fields. The candidate scores 0 on phone but +2 from
    // name + +2 from DOB, so it still appears in the results list.
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $otherTherapistUser = User::factory()->therapist()->create();
    $otherTherapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapistUser->id]);

    $existing = User::factory()->patient()->create([
        'first_name' => 'Aurelia',
        'last_name' => 'Hawthorne',
        'date_of_birth' => '1990-06-15',
        'phone' => '+96181000999',
    ]);
    Patient::factory()->create([
        'user_id' => $existing->id,
        'therapist_id' => $otherTherapistProfile->user_id,
    ]);

    $this->actingAs($therapistUser);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96171111111')
        ->set('addForm_firstName', 'Aurelia')
        ->set('addForm_lastName', 'Hawthorne')
        ->set('addForm_dob', '1990-06-15')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(1)
        ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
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

    $component = Livewire::test(PatientsList::class)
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

    $component = Livewire::test(PatientsList::class)->call('openAddModal');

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

it('returns multiple result cards when several patients share the searched name', function (): void {
    // The old flow returned exactly one match (->first()). The new
    // flow returns ALL matching candidates up to 20, so the therapist
    // can pick the correct row instead of being silently railroaded
    // into whichever the iterator happened to walk over first. Three
    // patients with the same name + three different DOBs is the
    // simplest shape that proves the cardinality changed.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    $khalils = collect([
        ['date_of_birth' => '1980-01-01', 'phone' => '+96181000001'],
        ['date_of_birth' => '1985-05-05', 'phone' => '+96181000002'],
        ['date_of_birth' => '1990-09-09', 'phone' => '+96181000003'],
    ])->map(function (array $row) use ($therapistAProfile) {
        $u = User::factory()->patient()->create([
            'first_name' => 'Khalil',
            'last_name' => 'Khoury',
        ] + $row);
        Patient::factory()->create([
            'user_id' => $u->id,
            'therapist_id' => $therapistAProfile->user_id,
        ]);

        return $u;
    });

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'Khalil')
        ->set('addForm_lastName', 'Khoury')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results')
        ->assertSet('tooManyResults', false);

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(3);

    $returnedIds = collect($results)
        ->map(fn (array $r): int => EncryptedId::decode((string) $r['encrypted_user_id']))
        ->sort()
        ->values()
        ->all();
    $seededIds = $khalils->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();

    expect($returnedIds)->toEqualCanonicalizing($seededIds);
});

it('sorts results so the exact phone match scores higher and appears first', function (): void {
    // Score table: exact phone = +3, partial phone = +2. A user with
    // the exact stored number must therefore precede a user whose
    // stored number merely shares a digit substring. This locks the
    // contract that the scored sort drives surface order - a
    // regression that swaps the comparison or drops the score would
    // silently bury the row the therapist is looking for.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    // Exact match: stored equals the digits the therapist will type.
    $exact = User::factory()->patient()->create([
        'first_name' => 'Ahmad',
        'last_name' => 'Karam',
        'phone' => '+96181995013',
    ]);
    Patient::factory()->create([
        'user_id' => $exact->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    // Partial match: stored contains the searched substring but is
    // not identical. Score +2, never +3.
    $partial = User::factory()->patient()->create([
        'first_name' => 'Other',
        'last_name' => 'Person',
        'phone' => '+961819950131234',
    ]);
    Patient::factory()->create([
        'user_id' => $partial->id,
        'therapist_id' => $therapistAProfile->user_id,
    ]);

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96181995013')
        ->set('addForm_email', 'tiebreaker@example.com')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results');

    $results = $component->get('searchResults');
    expect($results)->toHaveCount(2)
        ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $exact->id)
        ->and(EncryptedId::decode((string) $results[1]['encrypted_user_id']))->toBe((int) $partial->id);
});

it('switches to the toomany state when more than 20 candidates match', function (): void {
    // The cap exists because truncating silently would risk hiding
    // the correct row (it might be #23 in the iteration order, which
    // depends on insert order - not therapist intent). The UI asks
    // for a narrower query instead. 21 patients sharing a name is
    // the minimum shape that triggers the branch.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    foreach (range(1, 21) as $i) {
        $u = User::factory()->patient()->create([
            'first_name' => 'Common',
            'last_name' => 'Name',
            'phone' => '+9618100'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
        ]);
        Patient::factory()->create([
            'user_id' => $u->id,
            'therapist_id' => $therapistAProfile->user_id,
        ]);
    }

    $this->actingAs($therapistBUser);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'Common')
        ->set('addForm_lastName', 'Name')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'toomany')
        ->assertSet('tooManyResults', true)
        ->assertSet('searchResults', []);
});

it('caps the result list at exactly 20 entries when the candidate count is right at the threshold', function (): void {
    // 20 matches is the largest set the UI will render. The scrollable
    // list shows ALL of them; the 21st row is what would have flipped
    // the branch to 'toomany'. This pins the boundary so an off-by-one
    // (e.g. > 19, or take(19)) is loud.
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    foreach (range(1, 20) as $i) {
        $u = User::factory()->patient()->create([
            'first_name' => 'Cap',
            'last_name' => 'Boundary',
            'phone' => '+9618130'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
        ]);
        Patient::factory()->create([
            'user_id' => $u->id,
            'therapist_id' => $therapistAProfile->user_id,
        ]);
    }

    $this->actingAs($therapistBUser);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'Cap')
        ->set('addForm_lastName', 'Boundary')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertHasNoErrors()
        ->assertSet('searchState', 'results')
        ->assertSet('tooManyResults', false);

    expect($component->get('searchResults'))->toHaveCount(20);
});

it('creates a brand-new patient from the notfound branch', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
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

it('validates required fields when creating from the notfound branch', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170123457')
        ->set('addForm_firstName', '')
        ->set('addForm_lastName', 'Invalid')
        ->set('addForm_dob', '1991-04-12')
        ->set('addForm_gender', 'female')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertSet('searchState', 'notfound')
        ->call('createNewPatient')
        ->assertHasErrors(['addForm_firstName']);

    expect(
        Patient::query()
            ->whereHas('user', fn ($query) => $query->where('last_name', 'Invalid'))
            ->exists()
    )->toBeFalse();
});

it('refuses to createNewPatient outside the notfound state', function (): void {
    // Same defense as the addExistingPatient guard. createNewPatient
    // must only fire after a search returned notfound; otherwise we
    // would risk duplicating a user that is already in the system.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170123458')
        ->set('addForm_firstName', 'Skip')
        ->set('addForm_lastName', 'Guard')
        ->set('addForm_dob', '1990-01-01')
        ->set('addForm_gender', 'male')
        ->set('addForm_isClinicPatient', true)
        ->call('createNewPatient')
        ->assertHasNoErrors();

    expect(Patient::query()->count())->toBe(0);
});

it('redirects to patient profile after creating a brand-new patient', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999888')
        ->set('addForm_firstName', 'Redirect')
        ->set('addForm_lastName', 'Patient')
        ->set('addForm_dob', '1988-01-01')
        ->set('addForm_gender', 'male')
        ->set('addForm_isClinicPatient', true)
        ->call('searchPatient')
        ->assertSet('searchState', 'notfound')
        ->call('createNewPatient')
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

it('creates a patient directly without date of birth or gender', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999111')
        ->set('addForm_firstName', 'Direct')
        ->set('addForm_lastName', 'Create')
        ->set('addForm_isClinicPatient', true)
        ->call('createPatientDirectly')
        ->assertHasNoErrors()
        ->assertRedirect()
        ->assertDispatched('close-add-patient-modal');

    $patientUser = User::query()
        ->where('first_name', 'Direct')
        ->where('last_name', 'Create')
        ->where('phone', '+96170999111')
        ->first();

    expect($patientUser)->not->toBeNull()
        ->and($patientUser->date_of_birth)->toBeNull()
        ->and($patientUser->gender)->toBeNull();
});

it('creates a patient directly with only first name, last name, and phone', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999112')
        ->set('addForm_firstName', 'Minimal')
        ->set('addForm_lastName', 'Patient')
        ->call('createPatientDirectly')
        ->assertHasNoErrors()
        ->assertRedirect();

    $patient = Patient::query()
        ->whereHas('user', fn ($query) => $query
            ->where('first_name', 'Minimal')
            ->where('last_name', 'Patient')
            ->where('phone', '+96170999112'))
        ->first();

    expect($patient)->not->toBeNull()
        ->and($patient->is_clinic_patient)->toBeTrue()
        ->and($patient->user?->date_of_birth)->toBeNull()
        ->and($patient->user?->gender)->toBeNull();
});

it('requires phone on direct create when guardian is not enabled', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_firstName', 'No')
        ->set('addForm_lastName', 'Phone')
        ->set('addForm_isClinicPatient', true)
        ->call('createPatientDirectly')
        ->assertHasErrors(['addForm_phone']);
});

it('creates a patient directly when dob and gender are provided', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170999111')
        ->set('addForm_firstName', 'Direct')
        ->set('addForm_lastName', 'Create')
        ->set('addForm_dob', '1990-01-01')
        ->set('addForm_gender', 'male')
        ->set('addForm_isClinicPatient', true)
        ->call('createPatientDirectly')
        ->assertHasNoErrors()
        ->assertRedirect()
        ->assertDispatched('close-add-patient-modal');

    $patient = Patient::query()
        ->whereHas('user', fn ($query) => $query
            ->where('first_name', 'Direct')
            ->where('last_name', 'Create')
            ->where('phone', '+96170999111')
            ->where('date_of_birth', '1990-01-01')
            ->where('gender', 'male'))
        ->first();

    expect($patient)->not->toBeNull();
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

    Livewire::test(PatientsList::class)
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

it('redirects to patient profile after direct-create from the idle modal', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->call('openAddModal')
        ->set('addForm_phone', '+96170111222')
        ->set('addForm_firstName', 'Direct')
        ->set('addForm_lastName', 'Profile')
        ->set('addForm_dob', '1992-06-15')
        ->set('addForm_gender', 'female')
        ->set('addForm_isClinicPatient', true)
        ->call('createPatientDirectly')
        ->assertHasNoErrors()
        ->assertRedirect();

    $redirectUrl = $component->effects['redirect'] ?? '';
    expect($redirectUrl)->toContain('/physio-dashboard/patients/profile')
        ->and($redirectUrl)->toContain('patient_id=');
});

it('keeps the table filter search completely separate from the modal', function (): void {
    // Regression guard for the bug this refactor was created to fix:
    // typing into the table filter must never affect the Add Patient
    // modal, and vice versa. The two flows share no state - $search
    // drives the cursor query only, addForm_* drives the modal only.
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('search', 'something')
        ->assertSet('addForm_phone', '')
        ->call('openAddModal')
        ->set('addForm_phone', '+96170000000')
        ->assertSet('search', 'something');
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
            // The computed `patients` property now returns a
            // CursorPaginator. getCollection() returns the underlying
            // Illuminate\Support\Collection (->items() would return an
            // array, breaking the pluck chain).
            $ids = $patients->getCollection()->pluck('id')->all();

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

it('paginates by advancing $cursor in component state instead of navigating to a new URL', function (): void {
    // Regression coverage for the /physio-dashboard/physio-dashboard/...
    // double-path 404 bug. The fix moved pagination from
    // <a href="$patients->nextPageUrl()"> wire:navigate to a
    // wire:click="nextPage(...)" handler that updates the $cursor
    // component property. This test asserts the handler chain end-to-end:
    //   1. First render exposes a non-null nextCursor; currentPage = 1;
    //      offset = 0; totalCount equals the seeded row count.
    //   2. Calling nextPage() advances $cursor AND increments
    //      currentPage so the NB column and "Showing N-M" footer stay
    //      in sync. The next page returns the second batch of patients.
    //   3. The first page's patients do NOT appear on the second page.
    //   4. previousPage() returns the original first-page rows and
    //      decrements currentPage (floor-clamped at 1).
    //   5. resetCursor() rewinds both $cursor AND $currentPage.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    expect($component->get('totalCount'))->toBe(25)
        ->and($component->get('offset'))->toBe(0);

    $firstPagePaginator = $component->get('patients');
    $firstPageIds = $firstPagePaginator->getCollection()->pluck('id')->all();
    $nextCursor = $firstPagePaginator->nextCursor();

    expect(count($firstPageIds))->toBe(20)
        ->and($nextCursor)->not->toBeNull();

    $encodedNext = $nextCursor->encode();

    $component->call('nextPage', $encodedNext)
        ->assertSet('cursor', $encodedNext)
        ->assertSet('currentPage', 2);

    expect($component->get('offset'))->toBe(20)
        ->and($component->get('totalCount'))->toBe(25);

    $secondPagePaginator = $component->get('patients');
    $secondPageIds = $secondPagePaginator->getCollection()->pluck('id')->all();

    expect(count($secondPageIds))->toBe(5)
        ->and(array_intersect($firstPageIds, $secondPageIds))->toBe([]);

    $previousCursor = $secondPagePaginator->previousCursor();
    expect($previousCursor)->not->toBeNull();

    $component->call('previousPage', $previousCursor->encode())
        ->assertSet('currentPage', 1);

    $backIds = $component->get('patients')->getCollection()->pluck('id')->all();
    expect($backIds[0])->toBe($firstPageIds[0])
        ->and($component->get('offset'))->toBe(0);

    $component->call('previousPage', $previousCursor->encode())
        ->assertSet('currentPage', 1);
    expect($component->get('offset'))->toBe(0);

    $component->call('nextPage', $encodedNext)
        ->assertSet('currentPage', 2)
        ->call('resetCursor')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);
});

it('applies an immediate search override even when draftSearch is still stale', function (): void {
    // Regression: Apply/Enter used to race wire:model.live.debounce so the
    // next filter operation could run against the previous draftSearch.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $matchUser = User::factory()->patient()->create(['first_name' => 'OverrideMatch']);
    Patient::factory()->create(['user_id' => $matchUser->id, 'therapist_id' => $therapistProfile->user_id]);
    $otherUser = User::factory()->patient()->create(['first_name' => 'OtherPerson']);
    Patient::factory()->create(['user_id' => $otherUser->id, 'therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->assertSet('draftSearch', '')
        ->call('applyFilters', 'OverrideMatch')
        ->assertSet('search', 'OverrideMatch')
        ->assertSet('draftSearch', 'OverrideMatch')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    expect(Livewire::test(PatientsList::class)
        ->call('applyFilters', 'OverrideMatch')
        ->get('totalCount'))->toBe(1);
});

it('keeps filtered results when advancing to the next cursor page', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    for ($i = 0; $i < 25; $i++) {
        $patientUser = User::factory()->patient()->create(['first_name' => 'PagedFilter'.$i]);
        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistProfile->user_id,
        ]);
    }

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->call('applyFilters', 'PagedFilter');

    expect($component->get('totalCount'))->toBe(25);

    $next = $component->get('patients')->nextCursor()?->encode();
    expect($next)->not->toBeNull();

    $component->call('nextPage', $next)
        ->assertSet('currentPage', 2);

    expect($component->get('patients')->count())->toBe(5)
        ->and($component->get('totalCount'))->toBe(25)
        ->and($component->get('search'))->toBe('PagedFilter');
});

it('clears the cursor and resets currentPage when filters are applied', function (): void {
    // Cursors are keysets; the previous keyset is meaningless against a
    // new WHERE clause. applyFilters must rewind $cursor to null AND
    // $currentPage to 1 - otherwise the user stays mid-list.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    $encodedNext = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext)
        ->assertSet('cursor', $encodedNext)
        ->assertSet('currentPage', 2);

    $component->set('draftSearch', 'definitely-no-such-name')
        ->call('applyFilters')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1);

    $component->set('draftSearch', '')->call('applyFilters');
    $encodedNext2 = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext2)
        ->assertSet('cursor', $encodedNext2)
        ->assertSet('currentPage', 2);

    $component->call('applyFilters', null, 'closed')
        ->assertSet('cursor', null)
        ->assertSet('currentPage', 1)
        ->assertSet('caseStatusFilter', 'closed');
});

it('exposes a totalCount that respects the same filters as the row query', function (): void {
    // Drift between the rows query and the count query would print
    // wrong "of N" totals. The repository centralises the filter
    // builder so both queries see identical WHEREs; this test fences
    // that invariant against future copy-paste regressions.
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activePatients = Patient::factory()->count(7)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    }

    Patient::factory()->count(3)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $otherTherapistUser = User::factory()->therapist()->create();
    $otherTherapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapistUser->id]);
    Patient::factory()->count(4)->create(['therapist_id' => $otherTherapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('totalCount'))->toBe(10);

    $component->set('caseStatusFilter', 'open');
    expect($component->get('totalCount'))->toBe(7);

    $component->set('caseStatusFilter', 'closed');
    expect($component->get('totalCount'))->toBe(3);

    $component->set('caseStatusFilter', 'all');
    expect($component->get('totalCount'))->toBe(10);
});

it('keeps caseloadCount stable while totalCount follows table filters', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activePatients = Patient::factory()->count(4)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    }

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('caseloadCount'))->toBe(6)
        ->and($component->get('totalCount'))->toBe(6);

    $component->call('applyFilters', null, 'open');

    expect($component->get('caseloadCount'))->toBe(6)
        ->and($component->get('totalCount'))->toBe(4);
});

it('serves filtered patient counts from cache on subsequent renders', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(10)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test(PatientsList::class);

    $filteredCountQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(function (string $sql): bool {
            $normalized = strtolower($sql);

            return str_contains($normalized, 'count(')
                && str_contains($normalized, 'patients')
                && str_contains($normalized, 'users');
        })
        ->count();

    expect($filteredCountQueries)->toBe(0);
});

it('normalizes empty filter sentinels to all on apply', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('draftCaseStatusFilter', '')
        ->call('applyFilters')
        ->assertSet('caseStatusFilter', 'all');
});

it('round-trips URL query params q and case into filter props', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $match = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $match->user->update([
        'first_name' => 'UrlRound',
        'last_name' => 'Trip',
    ]);
    Injury::factory()->forPatient($match)->create(['status' => 'active']);

    Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::withQueryParams([
        'q' => 'UrlRound',
        'case' => 'open',
    ])->test(PatientsList::class);

    expect($component->get('search'))->toBe('UrlRound')
        ->and($component->get('caseStatusFilter'))->toBe('open')
        ->and($component->get('totalCount'))->toBe(1)
        ->and($component->get('caseloadCount'))->toBe(2);
});

it('does not narrow rows for a single-character search and shows the helper', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(3)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientsList::class)
        ->set('draftSearch', 'Z')
        ->call('applyFilters')
        ->assertSee('Type at least 2 characters to filter');

    $component = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'Z')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(3);
});

it('re-queries the full list when search is cleared and applied', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $match = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $match->user->update([
        'first_name' => 'PhysioEmpty',
        'last_name' => 'Match',
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'PhysioEmpty')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(1);

    $component
        ->set('draftSearch', '')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(3)
        ->and($component->get('cursor'))->toBeNull()
        ->and($component->get('currentPage'))->toBe(1);
});

it('treats all case/account defaults as unrestricted and ANDs search with case status', function (): void {
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $activeMatch = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $activeMatch->user->update([
        'first_name' => 'PhysioAnd',
        'last_name' => 'Active',
    ]);
    Injury::factory()->forPatient($activeMatch)->create(['status' => 'active']);

    $inactiveMatch = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $inactiveMatch->user->update([
        'first_name' => 'PhysioAnd',
        'last_name' => 'Inactive',
    ]);

    $activeOther = Patient::factory()->create([
        'therapist_id' => $therapistProfile->user_id,
    ]);
    $activeOther->user->update([
        'first_name' => 'OtherName',
        'last_name' => 'Active',
    ]);
    Injury::factory()->forPatient($activeOther)->create(['status' => 'active']);

    $this->actingAs($user);

    // Defaults / * -> all three.
    $defaults = Livewire::test(PatientsList::class)
        ->set('draftSearch', '*')
        ->call('applyFilters');

    expect($defaults->get('totalCount'))->toBe(3)
        ->and($defaults->get('caseStatusFilter'))->toBe('all');

    $openOnly = Livewire::test(PatientsList::class)
        ->set('draftSearch', '')
        ->call('applyFilters', null, 'open');

    expect($openOnly->get('totalCount'))->toBe(2);

    $anded = Livewire::test(PatientsList::class)
        ->set('draftSearch', 'PhysioAnd')
        ->call('applyFilters', null, 'open');

    expect($anded->get('totalCount'))->toBe(1);
    expect(collect($anded->get('patients')->items())->pluck('id')->all())
        ->toBe([$activeMatch->id]);
});

it('computes totalPages as ceil(totalCount / PER_PAGE) and stays in sync with currentPage', function (): void {
    // The "Page X of Y" footer indicator relies on totalPages rounding
    // up so a partial last page (e.g. 25 patients -> 2 pages, not 1.25)
    // is still counted. This test pins that arithmetic against a
    // realistic spread: 25 rows across PER_PAGE=20 -> 2 pages, with the
    // currentPage tracker stepping from 1 to 2 on nextPage. An empty
    // result set must yield totalPages = 0 so the footer (gated on
    // totalCount > 0) never renders "Page 1 of 0".
    $user = User::factory()->therapist()->create();
    $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Patient::factory()->count(25)->create(['therapist_id' => $therapistProfile->user_id]);

    $this->actingAs($user);

    $component = Livewire::test(PatientsList::class);

    expect($component->get('totalCount'))->toBe(25)
        ->and($component->get('totalPages'))->toBe(2)
        ->and($component->get('currentPage'))->toBe(1);

    $encodedNext = $component->get('patients')->nextCursor()->encode();
    $component->call('nextPage', $encodedNext);

    expect($component->get('currentPage'))->toBe(2)
        ->and($component->get('totalPages'))->toBe(2);

    $component->set('draftSearch', 'definitely-no-such-name')
        ->call('applyFilters');

    expect($component->get('totalCount'))->toBe(0)
        ->and($component->get('totalPages'))->toBe(0)
        ->and($component->get('currentPage'))->toBe(1);
});

describe('add patient modal - guardian capture', function (): void {
    it('hydrates add form fields from a browser payload before direct create', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', [
                'phone' => '',
                'firstName' => 'ali',
                'lastName' => 'el ali',
                'middleName' => '',
                'dob' => '2009-02-01',
                'gender' => 'male',
                'email' => '',
                'hasGuardian' => true,
                'isClinicPatient' => true,
                'isPrivatePatient' => false,
                'guardianFirstName' => 'father',
                'guardianLastName' => 'ali',
                'guardianPhone' => '+96181992222',
                'guardianRelationship' => 'father',
            ])
            ->assertHasNoErrors()
            ->assertRedirect();

        expect(Patient::query()->whereHas('user', fn ($query) => $query
            ->where('first_name', 'Ali')
            ->where('last_name', 'El Ali')
            ->where('date_of_birth', '2009-02-01')
            ->where('gender', 'male'))->exists())->toBeTrue();
    });

    it('requires all four guardian fields when the guardian checkbox is checked', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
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

        Livewire::test(PatientsList::class)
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

    it('treats a Lebanon mask prefix-only patient phone as blank when guardian details are provided', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', [
                'phone' => '+961',
                'firstName' => 'ali',
                'lastName' => 'ali',
                'middleName' => '',
                'dob' => '2000-01-01',
                'gender' => 'male',
                'email' => '',
                'hasGuardian' => true,
                'isClinicPatient' => true,
                'isPrivatePatient' => false,
                'guardianFirstName' => 'ali',
                'guardianLastName' => 'dad',
                'guardianPhone' => '+96181992222',
                'guardianRelationship' => 'father',
            ])
            ->assertHasNoErrors()
            ->assertRedirect();
    });

    it('surfaces a friendly error when neither patient phone nor guardian details are provided', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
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

    it('still creates a patient with phone only when guardian is not checked', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96170999222')
            ->set('addForm_firstName', 'Phone')
            ->set('addForm_lastName', 'Only')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_hasGuardian', false)
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertRedirect();

        $patient = Patient::query()
            ->whereHas('user', fn ($query) => $query
                ->where('first_name', 'Phone')
                ->where('last_name', 'Only')
                ->where('phone', '+96170999222'))
            ->first();

        expect($patient)->not->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeFalse();
    });

    it('resetAddModal clears all guardian properties', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170111555')
            ->set('addForm_guardianRelationship', 'mother')
            ->call('resetAddModal')
            ->assertSet('addForm_hasGuardian', false)
            ->assertSet('addForm_guardianFirstName', '')
            ->assertSet('addForm_guardianLastName', '')
            ->assertSet('addForm_guardianPhone', '')
            ->assertSet('addForm_guardianRelationship', '');
    });

    it('clears guardian field values when the guardian checkbox is unchecked', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Mary')
            ->set('addForm_guardianLastName', 'Guardian')
            ->set('addForm_guardianPhone', '+96170111555')
            ->set('addForm_guardianRelationship', 'mother')
            ->set('addForm_hasGuardian', false)
            ->assertSet('addForm_guardianFirstName', '')
            ->assertSet('addForm_guardianLastName', '')
            ->assertSet('addForm_guardianPhone', '')
            ->assertSet('addForm_guardianRelationship', '');
    });
});

describe('Add patient phone contact validation (+961 / 81999923)', function (): void {
    /**
     * @return array<string, mixed>
     */
    function addPatientPayload(array $overrides = []): array
    {
        return array_merge([
            'phone' => '',
            'firstName' => 'Hsen',
            'lastName' => 'Najdi',
            'middleName' => '',
            'dob' => '2000-01-01',
            'gender' => 'male',
            'email' => '',
            'hasGuardian' => false,
            'isClinicPatient' => true,
            'isPrivatePatient' => false,
            'guardianFirstName' => '',
            'guardianLastName' => '',
            'guardianPhone' => '',
            'guardianRelationship' => '',
        ], $overrides);
    }

    it('accepts +961 with 8-digit local 81999923 on create patient directly', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '+96181999923',
            ]))
            ->assertHasNoErrors()
            ->assertRedirect();

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'Hsen')
                    ->where('last_name', 'Najdi')
                    ->where('phone', '+96181999923'))
                ->exists()
        )->toBeTrue();
    });

    it('fails when patient phone is empty and guardian is not provided', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '',
            ]))
            ->assertHasErrors(['addForm_phone'])
            ->assertNotDispatched('close-add-patient-modal');
    });

    it('passes when patient phone is empty but guardian contact set is complete', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '',
                'hasGuardian' => true,
                'guardianFirstName' => 'Rana',
                'guardianLastName' => 'Haddad',
                'guardianPhone' => '+96170111555',
                'guardianRelationship' => 'mother',
            ]))
            ->assertHasNoErrors()
            ->assertRedirect();
    });

    it('rejects an invalid lebanon patient phone length', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '+961819999', // 6 local digits
            ]))
            ->assertHasErrors(['addForm_phone']);
    });

    it('clears the contact-details error after a valid phone is set', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload(['phone' => '']))
            ->assertHasErrors(['addForm_phone'])
            ->set('addForm_phone', '+96181999923')
            ->assertHasNoErrors(['addForm_phone']);
    });

    it('creates a patient from a country-code composed +961 seven-digit local number', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '+9611844622',
                'firstName' => 'Country',
                'lastName' => 'Picker',
            ]))
            ->assertHasNoErrors()
            ->assertRedirect();

        expect(
            User::query()
                ->where('first_name', 'Country')
                ->where('last_name', 'Picker')
                ->value('phone')
        )->toBe('+9611844622');
    });

    it('keeps a Livewire-synced phone when the form payload phone is empty after morph', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        // Simulates: Alpine wire.set already wrote E.164, but collectAddPatientFormPayload
        // read an empty hidden input after Livewire morph.
        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96181999923')
            ->call('createPatientDirectly', addPatientPayload([
                'phone' => '',
                'firstName' => 'Morph',
                'lastName' => 'Survivor',
            ]))
            ->assertHasNoErrors()
            ->assertRedirect();

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'Morph')
                    ->where('last_name', 'Survivor')
                    ->where('phone', '+96181999923'))
                ->exists()
        )->toBeTrue();
    });

    it('uses the same phone normalization for search and create', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        $payload = addPatientPayload([
            'phone' => '+961 81 999 923',
            'firstName' => 'Search',
            'lastName' => 'Create',
        ]);

        Livewire::test(PatientsList::class)
            ->call('openAddModal')
            ->call('searchPatient', $payload)
            ->assertHasNoErrors()
            ->assertSet('addForm_phone', '+96181999923')
            ->assertSet('searchState', 'notfound')
            ->set('addForm_isClinicPatient', true)
            ->call('createNewPatient', $payload)
            ->assertHasNoErrors()
            ->assertRedirect();

        expect(
            Patient::query()
                ->whereHas('user', fn ($query) => $query
                    ->where('first_name', 'Search')
                    ->where('last_name', 'Create')
                    ->where('phone', '+96181999923'))
                ->exists()
        )->toBeTrue();
    });
});
