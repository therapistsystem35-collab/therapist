<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Discharge summary edit + closed-case card chrome.
 */
test('physio edits discharge summary from open case detail', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-discharge-edit-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Discharge Edit Case',
        'injury_date' => '2026-06-01',
        'discharge_summary' => null,
    ]);

    $summary = 'E2e cleared for light activity '.random_int(100, 999);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Discharge summary');

    DomClick::selector($page, '[aria-label="Edit discharge summary"]');
    $page->wait(0.5);
    $page->assertSee('Edit Discharge Summary')
        ->assertPresent('#edit-case-field-discharge');

    $page->script(sprintf(
        <<<'JS'
            (() => {
                const input = document.querySelector('#edit-case-field-discharge');
                if (!input) throw new Error('discharge textarea missing');
                const setter = Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype, 'value').set;
                setter.call(input, %s);
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                input.dispatchEvent(new FocusEvent('blur', { bubbles: true }));
            })()
            JS,
        json_encode($summary, JSON_THROW_ON_ERROR),
    ));
    $page->wait(0.5);

    DomClick::text($page, 'Save summary');
    $page->wait(2);
    $page->assertSee($summary);

    expect($case->fresh()->discharge_summary)->toBe($summary);
})->group('e2e', 'e2e-phase-4');

test('physio sees discharge summary card on closed case', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-discharge-card-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'title' => 'E2e Discharge Card Case',
        'injury_date' => '2026-05-01',
        'end_date' => '2026-06-01',
        'discharge_summary' => 'Patient regained full strength; cleared for normal activity.',
    ]);

    PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    )
        ->resize(1280, 900)
        ->assertPresent('#discharge-summary-card')
        ->assertSee('Discharge summary')
        ->assertSee('Patient regained full strength; cleared for normal activity.');
})->group('e2e', 'e2e-phase-4');
