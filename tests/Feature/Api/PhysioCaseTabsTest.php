<?php

declare(strict_types=1);

/**
 * GET / PUT /api/physio/case-tabs: the case page's Customize layout, kept on the therapist's profile.
 */

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function caseTabsPhysio(array $profile = []): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create($profile);

    return $user;
}

it('shows every tab until one is switched off', function (): void {
    $this->actingAs(caseTabsPhysio())->getJson('/api/physio/case-tabs')
        ->assertOk()
        ->assertExactJson(['data' => ['hidden' => []]]);
});

it('saves the switched-off tabs in tab order and answers them as stored', function (): void {
    $physio = caseTabsPhysio();

    $this->actingAs($physio)->putJson('/api/physio/case-tabs', ['hidden' => ['files', 'icf', 'progress']])
        ->assertOk()
        ->assertExactJson(['data' => ['hidden' => ['progress', 'icf', 'files']]]);

    expect($physio->therapistProfile()->first()?->ui_preferences)->toBe(['case_tabs' => ['hidden' => ['progress', 'icf', 'files']]]);

    $this->actingAs($physio)->getJson('/api/physio/case-tabs')
        ->assertOk()
        ->assertExactJson(['data' => ['hidden' => ['progress', 'icf', 'files']]]);
});

it('turns every tab back on with an empty list and keeps other preferences', function (): void {
    $physio = caseTabsPhysio(['ui_preferences' => ['case_tabs' => ['hidden' => ['icf']], 'other' => 'kept']]);

    $this->actingAs($physio)->putJson('/api/physio/case-tabs', ['hidden' => []])
        ->assertOk()
        ->assertExactJson(['data' => ['hidden' => []]]);

    expect($physio->therapistProfile()->first()?->ui_preferences)->toBe(['case_tabs' => ['hidden' => []], 'other' => 'kept']);
});

it('rejects Overview, unknown tabs, duplicates and a missing list', function (array $payload, string $field): void {
    $physio = caseTabsPhysio();

    $this->actingAs($physio)->putJson('/api/physio/case-tabs', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($physio->therapistProfile()->first()?->ui_preferences)->toBeNull();
})->with([
    'overview' => [['hidden' => ['overview']], 'hidden.0'],
    'unknown' => [['hidden' => ['exam']], 'hidden.0'],
    'duplicate' => [['hidden' => ['icf', 'icf']], 'hidden.0'],
    'missing' => [[], 'hidden'],
    'not a list' => [['hidden' => 'icf'], 'hidden'],
]);

it('keeps the endpoints to therapists', function (): void {
    $patient = User::factory()->patient()->create();
    Patient::factory()->for($patient)->create();

    $this->actingAs($patient)->getJson('/api/physio/case-tabs')->assertForbidden();
    $this->actingAs($patient)->putJson('/api/physio/case-tabs', ['hidden' => []])->assertForbidden();
});
