<?php

declare(strict_types=1);

/**
 * React hosts for the remaining auth screens (X1) and the public booking flow (X2).
 * Blade URLs stay redirects. JSON is opt-in via Accept: application/json.
 */

use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';

beforeEach(function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
});

it('serves the forgot-password host when the preview is on', function (): void {
    $this->get('/next/forgot-password')->assertOk()->assertSee('__theralinkSpa', false);
});

it('hides the auth hosts when the preview is off', function (): void {
    config(['theralink.react_preview' => false]);

    $this->get('/next/forgot-password')->assertNotFound();
    $this->get('/next/two-factor-challenge')->assertNotFound();
});

it('returns the otp step as JSON and keeps the browser redirect', function (): void {
    $user = User::factory()->admin()->create();

    $this->post('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    $this->postJson('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertOk()
        ->assertJsonPath('redirect', '/next/verify-reset-otp');
});

it('returns the booking landing as JSON and keeps the html page', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")->assertOk()->assertSee('tlb-choice', false);

    $this->getJson("/book/{$slug}")
        ->assertOk()
        ->assertJsonPath('screen', 'landing')
        ->assertJsonStructure(['copy' => ['landing'], 'props']);
});

it('returns the next booking step as JSON instead of following the redirect', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->postJson("/book/{$slug}/type", ['patient_type' => 'new'])
        ->assertOk()
        ->assertJsonPath('redirect', "/book/{$slug}/time");
});

it('serves the booking host when the preview and booking are on', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/next/book/{$slug}")->assertOk()->assertSee('__theralinkSpa', false);
});

it('hides the booking host when the preview is off', function (): void {
    [, , $slug] = publicFlowSetUp();
    config(['theralink.react_preview' => false]);

    $this->get("/next/book/{$slug}")->assertNotFound();
});

it('serves the appointment link, exercise share and error hosts', function (): void {
    $code = str_repeat('a', 22);

    $this->get('/next/map/'.$code)->assertOk()->assertSee('__theralinkSpa', false);
    $this->get('/next/contact/'.$code)->assertOk()->assertSee('__theralinkSpa', false);
    $this->get('/next/errors/404')->assertOk()->assertSee('css/errors.css', false)->assertDontSee('admin-dashboard', false);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/next/errors/403')->assertOk()->assertSee('admin-dashboard', false);

    $this->get('/next/errors/418')->assertNotFound();

    config(['theralink.react_preview' => false]);
    $this->get('/next/errors/404')->assertNotFound();
    $this->get('/next/map/'.$code)->assertNotFound();
});
