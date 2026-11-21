<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * "Recent patients" dropdown under the Patients list search box (#patient-filter).
 * Recent rows are recorded by opening a patient profile in the same browser session.
 */
function plrsTherapist(): User
{
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-recent-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

function plrsPatient(User $therapist, string $firstName, string $lastName): Patient
{
    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => $firstName,
        'middle_name' => null,
        'last_name' => $lastName,
    ]);

    return $patient;
}

/** Open the profile (records the recent row), then the Patients list. */
function plrsOpenListAfterProfile(User $therapist, Patient $patient): mixed
{
    $page = PhysioPatientsBrowser::loginAndOpenProfile($therapist, (int) $patient->id);
    $page->assertSee('E2eRecent Alpha');

    return $page->navigate(PhysioPatientsBrowser::patientsListPath());
}

test('recent patients show when the empty search box is focused', function (): void {
    $therapist = plrsTherapist();
    $recent = plrsPatient($therapist, 'E2eRecent', 'Alpha');
    plrsPatient($therapist, 'E2eOther', 'Beta');

    $page = plrsOpenListAfterProfile($therapist, $recent);
    $page->click('#patient-filter');

    $page->assertVisible('.physio-patients-recent')
        ->assertSeeIn('.physio-patients-recent', 'E2eRecent Alpha')
        ->assertDontSeeIn('.physio-patients-recent', 'E2eOther Beta')
        ->assertNoJavaScriptErrors();

    if ($recent->file_no !== null && trim((string) $recent->file_no) !== '') {
        $page->assertSeeIn('.physio-patients-recent', 'File '.trim((string) $recent->file_no));
    }

    $page->click('.physio-patients-recent__row')
        ->assertPathEndsWith('/patients/profile')
        ->assertSee('E2eRecent Alpha');
})->group('e2e', 'e2e-phase-4');

test('arrow keys and Enter open a recent patient, Escape closes the list', function (): void {
    $therapist = plrsTherapist();
    $recent = plrsPatient($therapist, 'E2eRecent', 'Alpha');

    $page = plrsOpenListAfterProfile($therapist, $recent);
    $page->click('#patient-filter')
        ->assertVisible('.physio-patients-recent')
        ->keys('#patient-filter', 'Escape')
        ->assertMissing('.physio-patients-recent')
        ->click('#patient-filter')
        ->assertVisible('.physio-patients-recent')
        ->keys('#patient-filter', 'ArrowDown')
        ->assertAttributeContains('.physio-patients-recent__row', 'class', 'is-active')
        ->keys('#patient-filter', 'Enter')
        ->assertPathEndsWith('/patients/profile')
        ->assertSee('E2eRecent Alpha');
})->group('e2e', 'e2e-phase-4');

test('typing hides recent patients and the search still filters', function (): void {
    $therapist = plrsTherapist();
    $recent = plrsPatient($therapist, 'E2eRecent', 'Alpha');
    plrsPatient($therapist, 'E2eOther', 'Beta');

    $page = plrsOpenListAfterProfile($therapist, $recent);
    $page->click('#patient-filter')
        ->assertVisible('.physio-patients-recent')
        ->type('#patient-filter', 'E2eOther')
        ->assertMissing('.physio-patients-recent')
        // No recent row is active, so Enter applies the filter as before.
        ->keys('#patient-filter', 'Enter')
        ->assertPathEndsWith('/patients')
        ->assertSee('E2eOther Beta')
        ->assertDontSee('E2eRecent Alpha')
        ->assertNoJavaScriptErrors();
})->group('e2e', 'e2e-phase-4');

test('no recent patients shows nothing under the search box', function (): void {
    $therapist = plrsTherapist();
    plrsPatient($therapist, 'E2eRecent', 'Alpha');

    $page = AuthBrowser::openAs($therapist, PhysioPatientsBrowser::patientsListPath());
    $page->assertSee('E2eRecent Alpha')
        ->click('#patient-filter')
        // Let the fetch settle before asserting the list stayed hidden.
        ->wait(1)
        ->assertMissing('.physio-patients-recent')
        ->assertNoJavaScriptErrors();
})->group('e2e', 'e2e-phase-4');
