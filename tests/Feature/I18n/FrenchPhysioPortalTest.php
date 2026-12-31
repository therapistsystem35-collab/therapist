<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;

/*
| French in the physio portal (docs/[3] features/french-locale-plan.md, phase 5): a therapist can
| pick French once locales.french_enabled is on; the document and its language menu follow.
*/

function frenchPhysioTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

beforeEach(function (): void {
    $this->withHeader('Referer', rtrim((string) config('app.url'), '/').'/physio-dashboard');
});

it('saves French for a therapist while French is on', function (): void {
    config(['locales.french_enabled' => true]);
    $therapist = frenchPhysioTherapist();

    $this->actingAs($therapist)
        ->putJson('/api/locale', ['locale' => 'fr'])
        ->assertOk()
        ->assertJsonPath('data.locale', 'fr')
        ->assertCookie(PublicLocale::COOKIE_NAME, 'fr');

    expect($therapist->refresh()->locale)->toBe('fr');
});

it('serves the physio portal in French and lists French in its language menu', function (): void {
    config(['locales.french_enabled' => true]);

    $html = $this->actingAs(frenchPhysioTherapist())
        ->withCookie(PublicLocale::COOKIE_NAME, 'fr')
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('lang="fr"')
        ->and($html)->toContain('dir="ltr"')
        ->and($html)->toContain('"locales":["en","ar","fr"]');
});

it('reads a saved French choice as English once French is switched off', function (): void {
    config(['locales.french_enabled' => false]);

    $html = $this->actingAs(frenchPhysioTherapist())
        ->withCookie(PublicLocale::COOKIE_NAME, 'fr')
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('lang="en"')
        ->and($html)->toContain('"locales":["en","ar"]');
});
