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
 * Phase 4 — Physio clinical core: case → session panel, payment badge, closed case.
 */

/**
 * @return array{
 *     therapist: User,
 *     patient: \App\Domains\Patients\Models\Patient,
 *     case: Injury,
 *     session: WorkoutSession,
 *     sessionDateLabel: string
 * }
 */
function physioClinicalOpenCaseFixture(bool $closed = false): array
{
    (new TransactionCategorySeeder)->run();

    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-clinical-'.($closed ? 'closed' : 'open').'-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eClinic',
        'middle_name' => null,
        'last_name' => $closed ? 'Closed' : 'Open',
    ]);
    $patient->load('user');

    $caseFactory = Injury::factory()->forPatient($patient);
    $case = ($closed ? $caseFactory->closed() : $caseFactory)->create([
        'title' => $closed ? 'Closed Knee Case' : 'Open Knee Case',
        'injury_date' => '2026-06-01',
    ]);

    $sessionDate = '2026-07-10';
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => $sessionDate,
        'duration_minutes' => 45,
    ]);

    return [
        'therapist' => $therapist,
        'patient' => $patient,
        'case' => $case,
        'session' => $session,
        'sessionDateLabel' => 'Jul 10, 2026',
    ];
}

test('physio opens patient case and session panel from list click path', function (): void {
    [
        'therapist' => $therapist,
        'patient' => $patient,
        'case' => $case,
        'sessionDateLabel' => $sessionDateLabel,
    ] = physioClinicalOpenCaseFixture();

    $page = PhysioPatientsBrowser::loginAndOpenPatientsList($therapist);

    $page->resize(1280, 900)
        ->assertSee('E2eClinic Open');

    DomClick::selector($page, '[aria-label="View details for E2eClinic Open"]');
    $page->assertSee('E2eClinic Open')
        ->assertSee('Open Knee Case');

    DomClick::selector($page, '[aria-label="View case Open Knee Case"]');
    $page->assertSee('Sessions')
        ->assertSee($sessionDateLabel);

    DomClick::selector($page, '.pcd-session-card');
    $page->wait(1);
    $page->assertSee('Add Payment')
        ->assertSee('Not paid yet')
        ->assertSee('Session Info');
})->group('e2e', 'e2e-phase-4');

test('physio records session payment and sees Paid badge', function (): void {
    [
        'therapist' => $therapist,
        'patient' => $patient,
        'case' => $case,
        'session' => $session,
    ] = physioClinicalOpenCaseFixture();

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
        (int) $session->id,
    );

    $page->resize(1280, 900)
        ->assertSee('Not paid yet')
        ->assertSee('Add Payment');

    DomClick::text($page, 'Add Payment');
    $page->assertSee('Log a session fee for this visit.')
        ->fill('#session-payment-amount', '100')
        ->fill('#session-payment-date', '2026-07-10');

    DomClick::text($page, 'Save payment');
    $page->wait(1);
    $page->assertSee('Paid:')
        ->assertDontSee('Not paid yet');
})->group('e2e', 'e2e-phase-4');

test('closed case hides session write controls', function (): void {
    [
        'therapist' => $therapist,
        'patient' => $patient,
        'case' => $case,
        'session' => $session,
    ] = physioClinicalOpenCaseFixture(closed: true);

    PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
        (int) $session->id,
    )
        ->resize(1280, 900)
        ->assertSee('This case is closed. Data is read-only.')
        ->assertSee('Session Info')
        ->assertDontSee('Add Payment')
        ->assertDontSee('Edit Session')
        ->assertDontSee('Delete Session');
})->group('e2e', 'e2e-phase-4');

test('physio opens delete session modal and cancels', function (): void {
    [
        'therapist' => $therapist,
        'patient' => $patient,
        'case' => $case,
        'session' => $session,
    ] = physioClinicalOpenCaseFixture(closed: false);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
        (int) $session->id,
    );

    $page->resize(1280, 900)
        ->assertSee('Session Info')
        ->assertSee('Delete Session');

    DomClick::text($page, 'Delete Session');
    $page->assertSee('This action cannot be undone')
        ->assertPresent('#delete-session-confirm-input');

    $page->script(<<<'JS'
        (() => {
            const input = document.getElementById('delete-session-confirm-input');
            if (!input) throw new Error('delete confirm input missing');
            const modal = input.closest('.tm-modal') || input.closest('[role="dialog"]') || input.parentElement?.parentElement;
            const cancel = modal?.querySelector('button.tm-btn--cancel');
            if (!cancel) throw new Error('delete session Cancel missing');
            cancel.click();
        })()
    JS);
    $page->wait(0.5);
    $page->assertDontSee('This action cannot be undone');
})->group('e2e', 'e2e-phase-4');
