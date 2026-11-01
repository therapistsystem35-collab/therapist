<?php

declare(strict_types=1);

/**
 * React host for the private manage link (X3). Blade /booking/{token} stays a page or a redirect.
 * JSON is opt-in via Accept: application/json.
 */

require_once __DIR__.'/../Domains/Booking/Support/CreateRequestTestHelpers.php';

beforeEach(function (): void {
    $this->withoutVite();
    config(['theralink.react_preview' => true]);
});

it('keeps the manage page as html and returns the same screen as JSON', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    $this->get("/booking/{$token}")->assertOk()->assertSee('data-state="pending"', false);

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
        ->assertJsonPath('redirect', "/booking/{$token}");
});

it('serves the manage host when the preview is on and hides it when the preview is off', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    $this->get("/next/booking/{$token}")->assertOk()->assertSee('__theralinkSpa', false);

    config(['theralink.react_preview' => false]);

    $this->get("/next/booking/{$token}")->assertNotFound();
});
