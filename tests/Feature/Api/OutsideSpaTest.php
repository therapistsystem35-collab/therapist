<?php

declare(strict_types=1);

/**
 * React hosts for auth, booking, appointment links, and error screens.
 * JSON stays opt-in via Accept: application/json.
 */

use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';

// Online booking is a plan lever; these tests exercise the booking flows, so the plan includes it.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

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

it('answers a booking step with the next screen and its address, in one round trip', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->postJson("/book/{$slug}/type", ['patient_type' => 'new'])
        ->assertOk()
        ->assertJsonPath('screen', 'time')
        ->assertJsonPath('url', "/book/{$slug}/time")
        ->assertJsonMissingPath('redirect');

    // A browser still follows a normal redirect.
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect("/book/{$slug}/time");
});

it('serves the appointment link hosts on their real URLs', function (): void {
    $code = str_repeat('a', 22);

    $this->get('/map/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
    $this->get('/contact/'.$code)->assertNotFound()->assertSee('__theralinkSpa', false);
});
