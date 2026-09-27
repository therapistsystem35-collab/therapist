<?php

declare(strict_types=1);

use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Subjective folder + deep medical-history CRUD chrome.
 */

/**
 * @return array{therapist: User, patient: \App\Domains\Patients\Models\Patient}
 */
function e2eMhDeepFixture(string $suffix): array
{
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-mh-deep-'.$suffix.'-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eMhDeep',
        'middle_name' => null,
        'last_name' => ucfirst($suffix),
    ]);

    return compact('therapist', 'patient');
}

test('physio subjective info opens overview and mounts dymographic tab', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = e2eMhDeepFixture('subjective');

    $page = PhysioPatientsBrowser::loginAndOpenSubjectiveInfo($therapist, (int) $patient->id);
    $page->resize(1280, 900)
        ->assertSee('Overview')
        ->assertSee('Dymographic');

    DomClick::text($page, 'Dymographic');
    $page->wait(1);
    $page->assertSee('Dymographic');
})->group('e2e', 'e2e-phase-4');

test('physio medical history lists chronic row with edit and delete controls', function (): void {
    ['therapist' => $therapist, 'patient' => $patient] = e2eMhDeepFixture('chronic');
    $condition = 'E2e Asthma '.random_int(100, 999);

    MedicalHistory::factory()->chronic()->create([
        'user_id' => $patient->user_id,
        'chronic_disease' => $condition,
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenMedicalHistory($therapist, (int) $patient->id);
    $page->resize(1280, 900)
        ->assertSee('Chronic Conditions')
        ->assertSee($condition)
        ->assertDontSee('No chronic conditions yet')
        ->assertPresent('[aria-label="Edit '.$condition.'"]')
        ->assertPresent('[aria-label="Delete '.$condition.'"]')
        ->assertSee('+ Add condition');

    DomClick::selector($page, '[aria-label="Edit '.$condition.'"]');
    $page->wait(0.8);
    $page->assertSee('Save')
        ->assertSee('Cancel');

    DomClick::text($page, 'Cancel');
    $page->wait(0.5);
    $page->assertSee($condition)
        ->assertPresent('[aria-label="Edit '.$condition.'"]');
})->group('e2e', 'e2e-phase-4');
