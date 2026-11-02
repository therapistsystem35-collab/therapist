<?php

declare(strict_types=1);

/**
 * React hosts for auth, booking, appointment links, and error screens.
 * JSON stays opt-in via Accept: application/json. Old /next URLs redirect.
 */

use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';

beforeEach(function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
});

it('serves the forgot-password host on its real URL', function (): void {
    $this->get('/forgot-password')->assertOk()->assertSee('__theralinkSpa', false);
    $this->get('/next/forgot-password')->assertRedirect('/forgot-password');
    $this->get('/next/two-factor-challenge')->assertRedirect('/two-factor-challenge');
});

it('returns the otp step as JSON and keeps the browser redirect', function (): void {
    $user = User::factory()->admin()->create();

    $this->post('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    $this->postJson('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertOk()
        ->assertJsonPath('redirect', '/verify-reset-otp');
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

it('serves the booking host on its real URL and redirects the old preview URL', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")->assertOk()->assertSee('tlb-choice', false);
    $this->get("/next/book/{$slug}")->assertRedirect("/book/{$slug}");
});

it('serves the appointment link and error hosts on their real URLs', function (): void {
    $code = str_repeat('a', 22);

    $this->get('/map/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
    $this->get('/contact/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
    $this->get('/next/map/'.$code)->assertRedirect('/map/'.$code);
    $this->get('/errors/404')->assertOk()->assertSee('data-portal="public"', false)->assertDontSee('admin-dashboard', false);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/errors/403')->assertOk()->assertSee('admin-dashboard', false);

    $this->get('/errors/418')->assertNotFound();
    $this->get('/next/errors/404')->assertRedirect('/errors/404');
});
