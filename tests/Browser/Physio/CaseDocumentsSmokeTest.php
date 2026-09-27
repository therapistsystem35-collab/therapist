<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Case documents upload chrome.
 */
test('physio opens case documents page and upload panel then cancels', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-case-docs-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eDocs',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Documents Case',
        'injury_date' => '2026-06-01',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCaseDocuments(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Documents')
        ->assertSee('Files attached to E2e Documents Case')
        ->assertSee('Upload doc');

    DomClick::text($page, 'Upload doc');
    $page->wait(0.5);
    $page->assertSee('PDF, JPG, PNG');

    DomClick::text($page, 'Cancel');
    $page->wait(0.5);
    $page->assertSee('Upload doc');
})->group('e2e', 'e2e-phase-4');

test('physio case detail opens upload doc modal chrome', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-case-upload-modal-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Upload Modal Case',
        'injury_date' => '2026-06-01',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Upload doc');

    DomClick::text($page, 'Upload doc');
    $page->wait(0.5);
    $page->assertSee('PDF, JPG, PNG, WebP — max 20MB');

    DomClick::text($page, 'Cancel', '.tm-overlay.is-open');
})->group('e2e', 'e2e-phase-4');
