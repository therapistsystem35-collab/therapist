<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function localeEndpointTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

beforeEach(function (): void {
    $this->withHeader('Referer', rtrim((string) config('app.url'), '/').'/physio-dashboard');
});

it('rejects a guest', function (): void {
    $this->putJson('/api/locale', ['locale' => 'ar'])->assertUnauthorized();
});

it('writes the tl_locale cookie for a signed-in therapist', function (): void {
    $response = $this->actingAs(localeEndpointTherapist())
        ->putJson('/api/locale', ['locale' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.locale', 'ar')
        ->assertCookie('tl_locale', 'ar');

    $cookie = $response->getCookie('tl_locale', false);
    expect($cookie->getPath())->toBe('/')
        ->and($cookie->isHttpOnly())->toBeFalse()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBeGreaterThan(time() + 525_000 * 60 - 120);
});

it('lets a patient and an admin switch too', function (): void {
    $this->actingAs(User::factory()->patient()->create())
        ->putJson('/api/locale', ['locale' => 'en'])->assertOk()->assertCookie('tl_locale', 'en');

    $this->actingAs(User::factory()->admin()->create())
        ->putJson('/api/locale', ['locale' => 'ar'])->assertOk()->assertCookie('tl_locale', 'ar');
});

it('rejects an unsupported, missing or wrongly cased locale without a cookie', function (array $payload): void {
    $this->actingAs(localeEndpointTherapist())
        ->putJson('/api/locale', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('locale')
        ->assertCookieMissing('tl_locale');
})->with([
    'de' => [['locale' => 'de']],
    'fr while French is off' => [['locale' => 'fr']],
    'missing' => [[]],
    'AR' => [['locale' => 'AR']],
]);

it('no longer has the web PUT /locale route', function (): void {
    $this->putJson('/locale', ['locale' => 'ar'])->assertStatus(404);
});
