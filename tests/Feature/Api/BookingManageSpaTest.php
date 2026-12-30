<?php

declare(strict_types=1);

/**
 * The manage link is the React booking host with the screen embedded. JSON is opt-in via Accept: application/json.
 */

require_once __DIR__.'/../Domains/Booking/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/../Domains/Booking/Support/BookingScreenTestHelpers.php';

// Online booking is a plan lever; these tests exercise the booking flows, so the plan includes it.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

beforeEach(function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
});

it('keeps the manage page as html and returns the same screen as JSON', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    expect(bookingProps($this->get("/booking/{$token}")->assertOk())['view']['state'])->toBe('pending');

    $this->getJson("/booking/{$token}")
        ->assertOk()
        ->assertJsonPath('screen', 'manage')
        ->assertJsonPath('props.view.state', 'pending')
        ->assertJsonPath('props.screen.cancelRequest', true);
});

it('returns the gone screen as JSON for an unknown token', function (): void {
    createRequestSetUp();

    $this->getJson('/booking/'.str_repeat('a', 48))
        ->assertNotFound()
        ->assertJsonPath('screen', 'manage-gone');
});

it('returns the confirm step as JSON and keeps a browser cancel as a redirect', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    $this->getJson("/booking/{$token}/cancel/request")
        ->assertOk()
        ->assertJsonPath('screen', 'manage-confirm')
        ->assertJsonPath('props.kind', 'request');

    $this->post("/booking/{$token}/cancel/request")->assertRedirect("/booking/{$token}");

    $this->postJson("/booking/{$token}/cancel/request")
        ->assertOk()
        ->assertJsonPath('screen', 'manage')
        ->assertJsonPath('url', "/booking/{$token}");
});

it('serves the manage host on its real URL', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    expect(bookingProps($this->get("/booking/{$token}")->assertOk())['view']['state'])->toBe('pending');
});
