<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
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

    $page = PhysioPatientsBrowser::loginAndOpenPatientsList($therapist);
    $page->resize(1280, 900)
        ->assertSee('Add patient');

    DomClick::text($page, 'Add patient');
    $page->assertSee('Patient information')
        ->fill('#ap-phone-local', $localPhone)
        ->fill('#ap-first-name', $firstName)
        ->fill('#ap-last-name', $lastName);

    DomClick::text($page, '+ Create patient');
    $page->wait(2);
    $page->assertSee($fullName);
})->group('e2e', 'e2e-phase-4');

test('physio opens create case modal from patient profile', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('create-case');
    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'SpineCase',
        'middle_name' => null,
        'last_name' => 'Owner',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenProfile($therapist, (int) $patient->id);
    $page->resize(1280, 900)
        ->assertSee('New case');

    DomClick::text($page, 'New case');
    $page->assertSee('Create a new injury or rehabilitation case for this patient.')
        ->assertPresent('#case-create-title')
        ->assertPresent('#case-create-injury-date');
})->group('e2e', 'e2e-phase-4');

test('physio logs session records payment adds exercise and closes case', function (): void {
    ['therapist' => $therapist] = physioSpineTherapist('session-close');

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

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('New Session');

    DomClick::text($page, 'New Session');
    $page->assertSee('Log Session')
        ->fill('#pcd-session-date', $sessionDate)
        ->fill('#pcd-session-duration', '45');

    DomClick::text($page, 'Save session');
    $page->wait(2);
    $page->assertSee($sessionDateLabel);

    $sessionId = (int) WorkoutSession::query()
        ->where('injury_id', $case->id)
        ->orderByDesc('id')
        ->value('id');
    expect($sessionId)->toBeGreaterThan(0);

    $page->navigate(PhysioPatientsBrowser::caseDetailPath(
        (int) $patient->id,
        (int) $case->id,
        $sessionId,
    ));
    $page->wait(1);
    $page->assertSee('Add Payment')
        ->assertSee('Not paid yet');

    DomClick::text($page, 'Add Payment');
    $page->assertSee('Log a session fee for this visit.')
        ->fill('#session-payment-amount', '80')
        ->fill('#session-payment-date', $sessionDate);

    DomClick::text($page, 'Save payment');
    $page->wait(1);
    $page->assertSee('Paid:');

    DomClick::text($page, 'Add Exercise');
    $page->assertSee('Assign an exercise to this session.')
        ->assertPresent('#session-exercise-select');

    DomClick::text($page, 'Cancel', '.tm-overlay.is-open');
    $page->wait(0.3);

    DomClick::selector($page, '[aria-label="Case actions"]');
    $page->wait(0.3);
    $page->script(<<<'JS'
        (() => {
            const items = [...document.querySelectorAll('button.pcd-dropdown-item')];
            const close = items.find((el) => (el.innerText || '').includes('Close Case'));
            if (!close) throw new Error('Close Case menu item missing');
            close.click();
        })()
    JS);
    $page->assertSee('Mark this case as closed and record the end date.')
        ->fill('#close-case-end-date', '2026-07-20');

    $page->script(<<<'JS'
        (() => {
            const btn = document.querySelector('.tm-overlay.is-open button.tm-btn--primary[type="submit"], .tm-overlay.is-open button.tm-btn--primary');
            if (!btn) throw new Error('Close case submit missing');
            btn.click();
        })()
    JS);
    $page->wait(2);
    $page->assertSee('This case is closed. Data is read-only.');

    $page->navigate(PhysioPatientsBrowser::caseDetailPath(
        (int) $patient->id,
        (int) $case->id,
        $sessionId,
    ));
    $page->wait(1);
    $page->assertSee('This case is closed. Data is read-only.')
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

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('This case is closed. Data is read-only.');

    DomClick::selector($page, '[aria-label="Case actions"]');
    $page->wait(0.3);
    $page->script(<<<'JS'
        (() => {
            const items = [...document.querySelectorAll('button.pcd-dropdown-item')];
            const reopen = items.find((el) => (el.innerText || '').includes('Reopen Case'));
            if (!reopen) throw new Error('Reopen Case menu item missing');
            reopen.click();
        })()
    JS);
    $page->wait(2);
    $page->assertDontSee('This case is closed. Data is read-only.')
        ->assertSee('New Session');
})->group('e2e', 'e2e-phase-4');
