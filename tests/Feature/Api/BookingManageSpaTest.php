<?php

declare(strict_types=1);

/**
 * The manage link stays the rendered page. JSON is opt-in via Accept: application/json.
 * Old /next/booking URLs redirect to it.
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

it('serves the manage host on its real URL and redirects the old preview URL', function (): void {
    [$therapist, $locations] = createRequestSetUp();
    createRequestPhone($therapist);
    $token = createRequestSubmit($therapist, $locations[0])->plainToken;

    $this->get("/booking/{$token}")->assertOk()->assertSee('data-state="pending"', false);
    $this->get("/next/booking/{$token}")->assertRedirect("/booking/{$token}");
});
