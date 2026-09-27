<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Patient / case export PDF chrome (modal / menu — no download assert).
 */
test('physio opens export record modal from patient profile', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-export-profile-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eExport',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenProfile($therapist, (int) $patient->id);
    $page->resize(1280, 900);

    DomClick::selector($page, '[aria-label="More actions"]');
    $page->wait(0.3);
    $page->assertSee('Export record');

    DomClick::text($page, 'Export record');
    $page->wait(0.8);
    $page->assertPresent('.tm-overlay.is-open')
        ->assertSee('Export patient record')
        ->assertSee('Export PDF');

    DomClick::text($page, 'Cancel', '.tm-overlay.is-open');
})->group('e2e', 'e2e-phase-4');

test('physio case actions menu exposes export case control', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-export-case-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Export Case',
        'injury_date' => '2026-06-01',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900);

    DomClick::selector($page, '[aria-label="Case actions"]');
    $page->wait(0.3);
    $page->assertSee('Export case');
})->group('e2e', 'e2e-phase-4');
