<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 clinical spine — focused Browser journeys for manage patient → case → session.
 */

/**
 * @return array{therapist: User}
 */
function physioSpineTherapist(string $emailSuffix): array
{
    (new TransactionCategorySeeder)->run();

    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-spine-'.$emailSuffix.'-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    return compact('therapist');
}

test('physio creates a patient from the add-patient modal', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('create-patient');

    $localPhone = '71'.substr((string) random_int(1000000, 9999999), 0, 6);
    $firstName = 'Spine';
    $lastName = 'Create'.random_int(100, 999);
    $fullName = "{$firstName} {$lastName}";

    PhysioPatientsBrowser::loginAndOpenPatientsList($therapist)
        ->resize(1280, 900)
        ->click('.physio-patients-page button:has-text("Add patient"), button.pcd-btn--primary:has-text("Add patient")')
        ->assertSee('Patient information')
        ->fill('#ap-phone-local', $localPhone)
        ->fill('#ap-first-name', $firstName)
        ->fill('#ap-last-name', $lastName)
        ->click('button:has-text("+ Create patient")')
        ->assertSee($fullName)
        ->assertSee('View details');
})->group('e2e', 'e2e-phase-4');

test('physio creates a case from patient profile', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('create-case');
    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'SpineCase',
        'middle_name' => null,
        'last_name' => 'Owner',
    ]);
    $caseTitle = 'E2e Spine New Case';

    PhysioPatientsBrowser::loginAndOpenProfile($therapist, (int) $patient->id)
        ->resize(1280, 900)
        ->assertSee('New case')
        ->click('New case')
        ->assertSee('Create a new injury or rehabilitation case for this patient.')
        ->fill('#case-create-title', $caseTitle)
        ->select('#case-create-body-area', 'Knee')
        ->fill('#case-create-injury-date', '2026-06-01')
        ->click('Create case')
        ->assertSee($caseTitle)
        ->assertPresent('[aria-label="View case '.$caseTitle.'"]');
})->group('e2e', 'e2e-phase-4');

test('physio logs session records payment adds exercise and closes case', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('session-close');

    $exercise = Exercise::query()->create([
        'name' => 'E2e Spine Band Pull',
        'desc' => 'Clinical spine smoke',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'SpineFlow',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Spine Session Case',
        'injury_date' => '2026-06-01',
    ]);

    $sessionDate = '2026-07-18';
    $sessionDateLabel = 'Jul 18, 2026';

    PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    )
        ->resize(1280, 900)
        ->assertSee('New Session')
        ->click('New Session')
        ->assertSee('Log Session')
        ->fill('#pcd-session-date', $sessionDate)
        ->fill('#pcd-session-duration', '45')
        ->click('Save session')
        ->assertSee($sessionDateLabel)
        ->click($sessionDateLabel)
        ->assertSee('Add Payment')
        ->assertSee('Not paid yet')
        ->click('Add Payment')
        ->assertSee('Log a session fee for this visit.')
        ->fill('#session-payment-amount', '80')
        ->fill('#session-payment-date', $sessionDate)
        ->click('Save payment')
        ->assertSee('Paid:')
        ->click('Add Exercise')
        ->assertSee('Assign an exercise to this session.')
        ->click('.at-template-combobox__trigger')
        ->click('button.at-template-combobox__option:has-text("'.$exercise->name.'")')
        ->fill('#session-exercise-sets', '3')
        ->fill('#session-exercise-reps', '10')
        ->click('#add-session-exercise button[type="submit"], button.tm-btn--primary:has-text("Add exercise")')
        ->assertSee($exercise->name)
        ->click('[aria-label="Case actions"]')
        ->click('Close Case')
        ->assertSee('Mark this case as closed and record the end date.')
        ->fill('#close-case-end-date', '2026-07-20')
        ->click('button.tm-btn--primary:has-text("Close case")')
        ->assertSee('This case is closed. Data is read-only.')
        ->assertDontSee('Add Payment')
        ->assertDontSee('New Session');
})->group('e2e', 'e2e-phase-4');

test('physio reopens a closed case from case actions menu', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('reopen');

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eReopen',
        'middle_name' => null,
        'last_name' => 'Case',
    ]);

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'title' => 'Reopen Spine Case',
        'injury_date' => '2026-05-01',
        'end_date' => '2026-06-01',
    ]);

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => '2026-05-15',
        'duration_minutes' => 45,
    ]);

    PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    )
        ->resize(1280, 900)
        ->assertSee('This case is closed. Data is read-only.')
        ->click('[aria-label="Case actions"]')
        ->click('Reopen Case')
        ->assertDontSee('This case is closed. Data is read-only.')
        ->assertSee('New Session');
})->group('e2e', 'e2e-phase-4');
