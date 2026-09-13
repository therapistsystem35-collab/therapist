<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Pagination\CursorPaginator;

// Contract guarantees for the cursor-paginated patient list.
//
// These tests fence the four behaviours that broke or could regress
// when the repository moved from ->get() (unbounded Collection) to
// ->cursorPaginate(20):
//
//   1. Return type must be CursorPaginator (offset pagination is
//      forbidden — total counts are O(n) at high page depth).
//   2. Page size is respected (no accidental unbounded result set).
//   3. The `user` relation must be eager loaded — the original N+1
//      was the single biggest list-page slowdown.
//   4. Therapist scoping survives the JOIN + cursor combination
//      (a missing select('patients.*') would have leaked rows across
//      therapists once users.id overwrote patients.id during
//      hydration).
//
// Pest functional style only; never PHPUnit class style.

it('listForTherapist returns a CursorPaginator', function (): void {
    $therapist = TherapistProfile::factory()->create();
    Patient::factory()->count(5)->create(['therapist_id' => $therapist->user_id]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist((int) $therapist->user_id);

    expect($result)->toBeInstanceOf(CursorPaginator::class);
});

it('returns at most perPage patients per page', function (): void {
    $therapist = TherapistProfile::factory()->create();
    Patient::factory()->count(25)->create(['therapist_id' => $therapist->user_id]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist(
        therapistUserId: (int) $therapist->user_id,
        perPage: 20,
    );

    expect($result->count())->toBeLessThanOrEqual(20);
});

it('eager loads the user relation to prevent N+1', function (): void {
    $therapist = TherapistProfile::factory()->create();
    Patient::factory()->count(3)->create(['therapist_id' => $therapist->user_id]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist((int) $therapist->user_id);

    foreach ($result as $patient) {
        expect($patient->relationLoaded('user'))->toBeTrue();
    }
});

it('does not return patients from another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();

    Patient::factory()->count(3)->create(['therapist_id' => $therapistA->user_id]);
    Patient::factory()->count(2)->create(['therapist_id' => $therapistB->user_id]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist((int) $therapistA->user_id);

    expect($result->count())->toBe(3);

    foreach ($result as $patient) {
        expect($patient->therapist_id)->toBe($therapistA->user_id);
    }
});

it('filters patients by search term across name and email', function (): void {
    $therapist = TherapistProfile::factory()->create();

    $userA = User::factory()->patient()->create([
        'first_name' => 'Ahmad',
        'last_name' => 'Khalil',
        'email' => 'ahmad.khalil@example.com',
        'phone' => '+96170111222',
    ]);
    $userB = User::factory()->patient()->create([
        'first_name' => 'Sara',
        'last_name' => 'Haddad',
        'email' => 'sara.haddad@example.com',
        'phone' => '+96170333444',
    ]);

    Patient::factory()->create([
        'therapist_id' => $therapist->user_id,
        'user_id' => $userA->id,
    ]);
    Patient::factory()->create([
        'therapist_id' => $therapist->user_id,
        'user_id' => $userB->id,
    ]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist(
        therapistUserId: (int) $therapist->user_id,
        filters: new PhysioPatientListFilterData(search: 'ahmad'),
    );

    expect($result->count())->toBe(1)
        ->and($result->first()->user->first_name)->toBe('Ahmad');
});

it('filters patients by open and closed case status', function (): void {
    $therapist = TherapistProfile::factory()->create();

    $activePatients = Patient::factory()->count(3)->create([
        'therapist_id' => $therapist->user_id,
    ]);
    foreach ($activePatients as $patient) {
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    }

    $onHoldPatient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);
    Injury::factory()->forPatient($onHoldPatient)->create(['status' => 'on_hold']);

    Patient::factory()->count(2)->create([
        'therapist_id' => $therapist->user_id,
    ]);

    $open = app(PhysioPatientListRepository::class)->listForTherapist(
        therapistUserId: (int) $therapist->user_id,
        filters: new PhysioPatientListFilterData(caseStatusFilter: 'open'),
    );
    $closed = app(PhysioPatientListRepository::class)->listForTherapist(
        therapistUserId: (int) $therapist->user_id,
        filters: new PhysioPatientListFilterData(caseStatusFilter: 'closed'),
    );

    expect($open->count())->toBe(4)
        ->and($closed->count())->toBe(2);
});

it('hydrates Patient models (not users) when joining users', function (): void {
    // Regression guard for the `select('patients.*')` rule. Without
    // that select, `users.id` overwrites `patients.id` during
    // hydration and Eloquent constructs Patient instances whose `id`
    // is actually the user's id — silently corrupting every downstream
    // ->id lookup, URL generation, and pagination cursor.
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->user_id]);

    $result = app(PhysioPatientListRepository::class)->listForTherapist((int) $therapist->user_id);

    expect($result->first())->toBeInstanceOf(Patient::class)
        ->and($result->first()->id)->toBe($patient->id)
        ->and($result->first()->id)->not->toBe($patient->user_id);
});
