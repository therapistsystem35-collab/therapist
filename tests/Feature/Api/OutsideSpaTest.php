<?php

declare(strict_types=1);

/**
 * React hosts for auth, booking, appointment links, and error screens.
 * JSON stays opt-in via Accept: application/json.
 */

use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';

beforeEach(function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
});

it('serves the forgot-password host on its real URL', function (): void {
    $this->get('/forgot-password')->assertOk()->assertSee('__theralinkSpa', false);
});

it('returns the otp step as JSON and keeps the browser redirect', function (): void {
    $user = User::factory()->admin()->create();

    $this->post('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    $this->postJson('/forgot-password', withTurnstile(['input' => $user->email]))
        ->assertOk()
        ->assertJsonPath('redirect', '/verify-reset-otp');
});

it('returns the booking landing as JSON and keeps the html host', function (): void {
    [, , $slug] = publicFlowSetUp();

    expect(bookingScreen($this->get("/book/{$slug}")->assertOk())['screen'])->toBe('landing');

    $this->getJson("/book/{$slug}")
        ->assertOk()
        ->assertJsonPath('screen', 'landing')
        ->assertJsonStructure(['props' => ['header']]);
});

it('returns the next booking step as JSON instead of following the redirect', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->postJson("/book/{$slug}/type", ['patient_type' => 'new'])
        ->assertOk()
        ->assertJsonPath('redirect', "/book/{$slug}/time");
});

it('serves the appointment link and error hosts on their real URLs', function (): void {
    $code = str_repeat('a', 22);

    $this->get('/map/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
    $this->get('/contact/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
    $this->get('/errors/404')->assertOk()->assertSee('data-portal="public"', false)->assertDontSee('admin-dashboard', false);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/errors/403')->assertOk()->assertSee('admin-dashboard', false);

    $this->get('/errors/418')->assertNotFound();
});
