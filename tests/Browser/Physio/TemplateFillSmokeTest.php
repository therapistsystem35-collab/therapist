<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Assign / fill assessment template chrome on case detail.
 */
test('physio opens fill template modal for an assigned case assessment', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-tpl-fill-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eFill',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Template Fill Case',
        'injury_date' => '2026-06-01',
    ]);

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'E2e ROM Checklist',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    TemplateField::query()->create([
        'template_id' => $template->id,
        'label' => 'Response',
        'field_key' => 'response',
        'type' => 'text',
        'required' => false,
        'order_indx' => 1,
        'option_json' => null,
    ]);

    FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->id,
        'assigned_at' => now(),
        'filled_at' => null,
        'is_active' => true,
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Assessment templates')
        ->assertSee('E2e ROM Checklist')
        ->assertSee('Not yet filled')
        ->assertSee('Fill');

    DomClick::text($page, 'Fill');
    $page->wait(1);
    $page->assertSee('Review answers and edit directly')
        ->assertPresent('[aria-label="Assigned template form"]');

    DomClick::text($page, 'Close', '.tm-overlay.is-open');
    $page->wait(0.5);
    $page->assertSee('Not yet filled');
})->group('e2e', 'e2e-phase-4');

test('physio opens assign template modal from case assessment column', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-tpl-assign-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'E2e Assign Template Case',
        'injury_date' => '2026-06-01',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $case->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Assign template');

    DomClick::text($page, 'Assign template');
    $page->wait(0.5);
    $page->assertSee('Assign template');

    DomClick::text($page, 'Cancel', '.tm-overlay.is-open');
})->group('e2e', 'e2e-phase-4');
