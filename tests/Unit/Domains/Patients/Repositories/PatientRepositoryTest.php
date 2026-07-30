<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

it('does not return patients belonging to another therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);

    $result = app(IPatientRepository::class)
        ->findForTherapist((int) $patient->id, (int) $therapist2->user_id);

    expect($result)->toBeNull();
});

it('returns the correct patient for the owning therapist', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $result = app(IPatientRepository::class)
        ->findForTherapist((int) $patient->id, (int) $therapist->user_id);

    expect($result)->not->toBeNull()
        ->and($result->id)->toBe($patient->id);
});

it('lists only patients linked to the requesting therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $owned = makePatient((int) $therapist1->user_id);
    makePatient((int) $therapist2->user_id);

    // listForTherapist takes the therapist user id directly.
    $results = app(IPatientRepository::class)->listForTherapist((int) $therapist1->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($owned->id);
});

it('returns null when the patient record does not exist for the therapist', function () {
    $therapist = makeTherapistProfile();

    $result = app(IPatientRepository::class)
        ->findForTherapist(999999, (int) $therapist->user_id);

    expect($result)->toBeNull();
});

it('filters patients by search term for the therapist', function () {
    $therapist = makeTherapistProfile();

    $match = makePatient((int) $therapist->user_id);
    $match->user->update([
        'first_name' => 'Aurelia',
        'middle_name' => 'Beatrix',
        'last_name' => 'Hawthorne',
        'phone' => '+96171234567',
        'email' => 'aurelia.hawthorne@example.com',
    ]);

    $other = makePatient((int) $therapist->user_id);
    $other->user->update([
        'first_name' => 'Roland',
        'middle_name' => null,
        'last_name' => 'Smith',
        'phone' => '+96170000001',
        'email' => 'roland.smith@example.com',
    ]);

    $repo = app(IPatientRepository::class);
    $therapistUserId = (int) $therapist->user_id;

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'Aurelia')))
        ->toHaveCount(1)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'Aurelia'))->first()->id)->toBe($match->id);

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'hawthorne')))
        ->toHaveCount(1)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'hawthorne'))->first()->id)->toBe($match->id);

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'Aurelia Hawthorne')))
        ->toHaveCount(1)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'Aurelia Hawthorne'))->first()->id)->toBe($match->id);

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: '71234567')))
        ->toHaveCount(1)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: '71234567'))->first()->id)->toBe($match->id);

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'aurelia.hawthorne@example.com')))
        ->toHaveCount(1)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'aurelia.hawthorne@example.com'))->first()->id)->toBe($match->id);

    $otherTherapist = makeTherapistProfile();
    $otherTherapistPatient = makePatient((int) $otherTherapist->user_id);
    $otherTherapistPatient->user->update([
        'first_name' => 'Aurelia',
        'last_name' => 'Hawthorne',
    ]);

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'NoSuchThingZZZ')))
        ->toHaveCount(0);
});

// ═════════════════════════════════════════════════════════════════════════════
// searchForTherapist — typeahead used by the appointment slide-over
// ═════════════════════════════════════════════════════════════════════════════

it('searchForTherapist returns patients matching name for this therapist', function () {
    $therapist = makeTherapistProfile();
    $match     = makePatient((int) $therapist->user_id);
    $match->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    $other = makePatient((int) $therapist->user_id);
    $other->user->update(['first_name' => 'Roland', 'last_name' => 'Smith']);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'aurelia');

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($match->id);
});

it('searchForTherapist does not return patients belonging to another therapist', function () {
    $t1 = makeTherapistProfile();
    $t2 = makeTherapistProfile();

    $mine = makePatient((int) $t1->user_id);
    $mine->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

    $foreign = makePatient((int) $t2->user_id);
    $foreign->user->update(['first_name' => 'Shared', 'last_name' => 'Name']);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $t1->user_id, 'shared');

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($mine->id);
});

it('searchForTherapist is case insensitive', function () {
    $therapist = makeTherapistProfile();
    $patient   = makePatient((int) $therapist->user_id);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    $repo      = app(IPatientRepository::class);
    $therapistUserId = (int) $therapist->user_id;

    expect($repo->searchForTherapist($therapistUserId, 'aurelia'))->toHaveCount(1)
        ->and($repo->searchForTherapist($therapistUserId, 'AURELIA'))->toHaveCount(1)
        ->and($repo->searchForTherapist($therapistUserId, 'AuReLiA'))->toHaveCount(1)
        ->and($repo->searchForTherapist($therapistUserId, 'hawthorne'))->toHaveCount(1);
});

it('searchForTherapist returns an empty collection when no patient matches', function () {
    $therapist = makeTherapistProfile();
    $patient   = makePatient((int) $therapist->user_id);
    $patient->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'zzznosuchname');

    expect($results)->toBeEmpty();
});

it('searchForTherapist respects the limit parameter', function () {
    $therapist = makeTherapistProfile();

    foreach (range(1, 6) as $i) {
        $p = makePatient((int) $therapist->user_id);
        $p->user->update(['first_name' => 'Shared'.$i, 'last_name' => 'Lastname']);
    }

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'shared', 3);

    expect($results)->toHaveCount(3);
});

it('searchForTherapist returns at most 10 results by default', function () {
    $therapist = makeTherapistProfile();

    foreach (range(1, 15) as $i) {
        $p = makePatient((int) $therapist->user_id);
        $p->user->update(['first_name' => 'Bulk'.$i, 'last_name' => 'Sample']);
    }

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'bulk');

    expect($results)->toHaveCount(10);
});

it('searchForTherapist eager loads user first_name, last_name, and phone', function () {
    $therapist = makeTherapistProfile();
    $patient   = makePatient((int) $therapist->user_id);
    $patient->user->update([
        'first_name' => 'Aurelia',
        'last_name'  => 'Hawthorne',
        'phone'      => '+1-555-0142',
    ]);

    $result = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'aurelia')
        ->first();

    expect($result->relationLoaded('user'))->toBeTrue()
        ->and($result->user->first_name)->toBe('Aurelia')
        ->and($result->user->last_name)->toBe('Hawthorne')
        ->and($result->user->phone)->toBe('+1-555-0142');
});

// ─── searchForTherapist — phone search ─────────────────────────────────────
// Phone is encrypted at rest, so the repository filters in PHP after a
// bounded SELECT. These tests pin the digit-substring matching and the
// digits-only branching rule: a term that contains letters routes to the
// SQL name search, anything else (digits + spaces/dashes/parens) routes
// to the in-PHP phone filter against the decrypted column.

it('searchForTherapist matches an exact stored phone number', function () {
    $therapist = makeTherapistProfile();
    $match     = makePatient((int) $therapist->user_id);
    $match->user->update([
        'first_name' => 'Zara',
        'last_name'  => 'Klein',
        'phone'      => '+1-555-0142',
    ]);

    $noise = makePatient((int) $therapist->user_id);
    $noise->user->update(['phone' => '+1-555-9999']);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, '+1-555-0142');

    $ids = $results->pluck('id')->all();

    expect($ids)->toContain($match->id)
        ->and($ids)->not->toContain($noise->id);
});

it('searchForTherapist matches a partial phone substring of digits', function () {
    $therapist = makeTherapistProfile();
    $match     = makePatient((int) $therapist->user_id);
    $match->user->update([
        'first_name' => 'Zara',
        'last_name'  => 'Klein',
        'phone'      => '+1-555-0142',
    ]);

    $noise = makePatient((int) $therapist->user_id);
    $noise->user->update(['phone' => '+1-555-9999']);

    // "0142" is the trailing slice of $match's phone; the repository must
    // strip non-digits from both sides before comparing.
    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, '0142');

    $ids = $results->pluck('id')->all();

    expect($ids)->toContain($match->id)
        ->and($ids)->not->toContain($noise->id);
});

it('searchForTherapist ignores formatting punctuation in the phone term', function () {
    $therapist = makeTherapistProfile();
    $match     = makePatient((int) $therapist->user_id);
    $match->user->update([
        'first_name' => 'Zara',
        'last_name'  => 'Klein',
        'phone'      => '+15550142',
    ]);

    // Caller types "(555) 0142" — the digits-only normalisation must still
    // find the patient even though the punctuation does not match.
    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, '(555) 0142');

    expect($results->pluck('id')->all())->toContain($match->id);
});

it('searchForTherapist routes a digits-only term through the phone branch (Round 2)', function () {
    // Round 2 reworked the search to be branchy on input shape, not on a
    // digit-count threshold: anything that is digits + punctuation goes
    // straight to the phone filter, anything containing letters goes to
    // the SQL name search. "555" is digits-only → phone branch → matches
    // "+1-555-0142" by substring.
    $therapist = makeTherapistProfile();
    $patient   = makePatient((int) $therapist->user_id);
    $patient->user->update([
        'first_name' => 'Zara',
        'last_name'  => 'Klein',
        'phone'      => '+1-555-0142',
    ]);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, '555');

    expect($results->pluck('id')->all())->toContain($patient->id);
});

it('searchForTherapist routes a term with letters through the SQL name branch (Round 2)', function () {
    // Any letter in the input flips the search back to the SQL name path.
    // We prove the phone column is NOT consulted by giving the patient a
    // name that has no overlap with any digit substring of their phone
    // and searching for the letter portion.
    $therapist = makeTherapistProfile();
    $match     = makePatient((int) $therapist->user_id);
    $match->user->update([
        'first_name' => 'Hassan',
        'last_name'  => 'Ali',
        'phone'      => '+1-555-0142',
    ]);

    $noise = makePatient((int) $therapist->user_id);
    $noise->user->update([
        'first_name' => 'Mira',
        'last_name'  => 'Smith',
        'phone'      => '+1-555-9999',
    ]);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'hassan');

    $ids = $results->pluck('id')->all();

    expect($ids)->toContain($match->id)
        ->and($ids)->not->toContain($noise->id);
});

it('searchForTherapist does not return another therapist patients via phone match', function () {
    $t1     = makeTherapistProfile();
    $t2     = makeTherapistProfile();
    $mine   = makePatient((int) $t1->user_id);
    $other  = makePatient((int) $t2->user_id);

    // `users.phone` is unique, so we cannot reuse the literal value. Both
    // patients share the digit substring "0142" so the in-PHP filter would
    // match them both — except the SQL pre-scope to this therapist's rows
    // must drop the foreign patient before we ever apply the digit check.
    $mine->user->update(['phone'  => '+1-555-0142']);
    $other->user->update(['phone' => '+1-444-0142']);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $t1->user_id, '0142');

    $ids = $results->pluck('id')->all();

    expect($ids)->toContain($mine->id)
        ->and($ids)->not->toContain($other->id);
});

it('searchForTherapist returns a single row per patient when the phone branch fires', function () {
    // Round 2: the search is now branchy — a digits-only term goes ONLY to
    // the phone filter, never to the name LIKE. There is no merge/dedup
    // step anymore, but a single patient must still surface exactly once.
    // We use a digits-only term to ensure we exercise the phone branch
    // path that previously needed the unique('id') call.
    $therapist = makeTherapistProfile();
    $patient   = makePatient((int) $therapist->user_id);
    $patient->user->update([
        'first_name' => 'Aurelia',
        'last_name'  => 'Hawthorne',
        'phone'      => '+1-555-2873542',
    ]);

    $results = app(IPatientRepository::class)
        ->searchForTherapist((int) $therapist->user_id, '2873');

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($patient->id);
});

it('createPatientUser rejects a duplicate email when the phone is new', function (): void {
    User::factory()->patient()->create([
        'email' => 'taken@example.com',
        'phone' => '+96170111001',
    ]);

    expect(fn () => app(IPatientRepository::class)->createPatientUser([
        'first_name' => 'New',
        'middle_name' => null,
        'last_name' => 'Patient',
        'email' => 'taken@example.com',
        'phone' => '+96170999222',
        'date_of_birth' => '2000-01-01',
        'gender' => 'male',
        'password' => 'secret-password',
        'role' => 'patient',
        'is_active' => true,
    ]))->toThrow(RuntimeException::class, 'This email address is already registered.');
});

it('searchDropdown scopes correlated subqueries to the therapist via bound parameters', function () {
    $therapist = makeTherapistProfile();
    $otherTherapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $patient->update(['file_no' => 'TL-9001']);

    makePatient((int) $otherTherapist->user_id);

    $results = app(IPatientRepository::class)
        ->searchDropdown((int) $therapist->user_id, $patient->user->first_name, 10);

    expect($results)->toHaveCount(1)
        ->and((int) $results->first()->id)->toBe((int) $patient->user_id)
        ->and($results->first()->file_no)->toBe('TL-9001')
        ->and((int) $results->first()->patient_id)->toBe((int) $patient->id)
        ->and((bool) $results->first()->is_my_patient)->toBeTrue();
});
