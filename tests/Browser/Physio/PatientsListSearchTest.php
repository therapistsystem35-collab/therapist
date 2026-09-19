<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 4 — Physio patients list search (Pattern A filter bar).
 *
 * Apply is wired to Enter on #patient-filter; bare click('Apply') hangs in Playwright
 * waiting on the filterbar button (Livewire/Alpine, no full navigation).
 */
test('patients list search narrows visible rows after Apply', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-search-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $match = makePatient((int) $therapist->id);
    $match->user->update([
        'first_name' => 'E2eMatch',
        'middle_name' => null,
        'last_name' => 'Alpha',
    ]);

    $other = makePatient((int) $therapist->id);
    $other->user->update([
        'first_name' => 'E2eOther',
        'middle_name' => null,
        'last_name' => 'Beta',
    ]);

    $page = PhysioPatientsBrowser::loginAndOpenPatientsList($therapist);

    $page->resize(1280, 900)
        ->assertSee('E2eMatch Alpha')
        ->assertSee('E2eOther Beta')
        ->fill('#patient-filter', 'E2eMatch')
        ->wait(1);

    DomClick::selector($page, '.physio-patients-filterbar__actions button.physio-patients-filterbar__btn--white');

    $page->assertSee('E2eMatch Alpha')
        ->assertDontSee('E2eOther Beta');
})->group('e2e', 'e2e-phase-4');
