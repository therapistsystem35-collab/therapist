<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Profile page scripts on both entry paths:
 * - modal-draft.js is panel-wide, so a wire:navigate entry from a page that never
 *   loaded it still has theralinkModalDraftMixin when the new-case modal opens.
 * - the case form's theralinkCatalogTypeahead script carries the CSP nonce.
 */
function ppslSetup(): array
{
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-scripts-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update(['first_name' => 'E2eScripts', 'middle_name' => null, 'last_name' => 'Patient']);

    return [$therapist, $patient];
}

function ppslOpenNewCaseAndUseTypeahead(mixed $page): mixed
{
    return $page->assertSee('E2eScripts Patient')
        ->click('New case')
        ->assertVisible('#case-create-title')
        ->type('#case-create-title', 'Neck')
        ->assertVisible('#case-create-title-suggestions')
        ->assertSeeIn('#case-create-title-suggestions', 'Neck');
}

test('wire:navigate from the dashboard to a profile opens the new-case modal with a working typeahead', function (): void {
    /** @var Patient $patient */
    [$therapist, $patient] = ppslSetup();

    $page = AuthBrowser::openDashboard($therapist);

    // Installed before the navigate, so it sees violations from the profile's scripts.
    $page->script(<<<'JS'
        (() => {
            window.__e2eCspViolations = [];
            document.addEventListener('securitypolicyviolation', (event) => {
                window.__e2eCspViolations.push(event.violatedDirective + ' ' + event.blockedURI);
            });
        })()
    JS);

    $page->script(sprintf(
        'window.Livewire.navigate(%s)',
        json_encode(PhysioPatientsBrowser::profilePath((int) $patient->id)),
    ));

    ppslOpenNewCaseAndUseTypeahead($page)
        ->assertScript('typeof window.theralinkModalDraftMixin', 'function')
        ->assertScript('window.__e2eCspViolations.length', 0)
        ->assertNoJavaScriptErrors();
})->group('e2e', 'e2e-phase-4');

test('a full profile load has no inline script without a nonce and the typeahead works', function (): void {
    /** @var Patient $patient */
    [$therapist, $patient] = ppslSetup();

    $page = PhysioPatientsBrowser::loginAndOpenProfile($therapist, (int) $patient->id);

    $page->assertScript(<<<'JS'
        [...document.querySelectorAll('script:not([src]):not([nonce])')]
            .filter((script) => ! ['application/json', 'text/template'].includes(script.type))
            .length
    JS, 0);

    ppslOpenNewCaseAndUseTypeahead($page)
        ->assertScript('typeof window.theralinkCatalogTypeahead', 'function')
        ->assertNoJavaScriptErrors();
})->group('e2e', 'e2e-phase-4');
