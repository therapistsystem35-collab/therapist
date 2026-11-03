<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Track A (8-react-only-frontend-plan.md): a browser opening a booking page gets the React host
| document, with the same payload a JSON client gets embedded as spa.booking, the same status,
| and the same private headers.
*/

beforeEach(function (): void {
    config()->set('booking.react_pages', true);
});

/**
 * The embedded payload of the document at $url equals GET $url as JSON.
 */
function bookingHostMatchesJson(string $url, int $status): TestResponse
{
    $document = test()->get($url)->assertStatus($status);
    $json = test()->getJson($url)->assertStatus($status);

    expect($document->headers->get('Content-Type'))->toContain('text/html')
        ->and($document->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($document->headers->get('Cache-Control'))->toContain('no-store')
        ->and($document->getContent())->toContain('data-portal="booking"');

    // The CSP nonce is new on every request.
    $embedded = spaDocumentBootstrap($document)['spa']['booking'] ?? [];
    $expected = (array) $json->json();
    unset($embedded['props']['cspNonce'], $expected['props']['cspNonce']);

    expect($embedded)->toBe($expected, "The embedded payload of {$url} differs from its JSON.");

    return $document;
}

it('embeds every step of the flow in the host document', function (): void {
    [, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);

    bookingHostMatchesJson("/book/{$slug}", 200);
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    bookingHostMatchesJson("/book/{$slug}/location", 200);
    $this->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    bookingHostMatchesJson("/book/{$slug}/time?date=2026-11-04", 200);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    bookingHostMatchesJson("/book/{$slug}/details", 200);
    publicFlowNewDetails($slug);
    $review = bookingHostMatchesJson("/book/{$slug}/review", 200);

    expect(spaDocumentBootstrap($review)['spa']['booking']['screen'])->toBe('review');
});

it('keeps the status of the closed, inactive and gone screens', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    bookingHostMatchesJson("/book/{$slug}", 200);
    bookingHostMatchesJson('/book/does-not-exist', 404);
    bookingHostMatchesJson('/booking/'.str_repeat('z', 48), 404);
});

it('keeps the 429 of a rate limited screen', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.slots_per_ip_per_minute', 1);
    $this->getJson("/book/{$slug}")->assertOk();

    bookingHostMatchesJson("/book/{$slug}", 429);
});

it('serves the Blade page while the flag is off', function (): void {
    config()->set('booking.react_pages', false);
    [, , $slug] = publicFlowSetUp();

    $response = $this->get("/book/{$slug}")->assertOk();

    expect($response->getContent())->not->toContain('id="app-bootstrap"');
});
