<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\PainPoint;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Pain map thumbnail + editor modal chrome.
 */
test('physio opens empty pain map modal from case detail thumbnail', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-pain-empty-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Pain Map Case',
        'injury_date' => '2026-06-01',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Pain map')
        ->assertSee('Not yet assessed');

    DomClick::selector($page, 'button.pcd-pain-map-thumb');
    $page->wait(1);
    $page->assertSee('Pain Map')
        ->assertPresent('#pain-map-image')
        ->assertSee('Clear all');

    DomClick::selector($page, '.tm-overlay.is-open [aria-label="Close"]');
    $page->wait(0.5);
    $page->assertSee('Not yet assessed');
})->group('e2e', 'e2e-phase-4');

test('physio opens populated pain map modal and keeps markers chrome', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-pain-dots-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Pain Dots Case',
        'injury_date' => '2026-06-01',
    ]);

    PainPoint::query()->create([
        'injury_id' => $case->id,
        'x' => 0.4,
        'y' => 0.3,
        'severity' => 'severe',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Pain map')
        ->assertDontSee('Not yet assessed');

    DomClick::selector($page, 'button.pcd-pain-map-thumb');
    $page->wait(1);
    $page->assertSee('Pain Map')
        ->assertPresent('.pcd-pain-map-marker--severe');

    DomClick::selector($page, '.tm-overlay.is-open [aria-label="Close"]');
})->group('e2e', 'e2e-phase-4');
