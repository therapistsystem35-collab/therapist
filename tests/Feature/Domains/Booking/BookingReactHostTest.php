<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| A browser opening a booking page gets the React host
| document, with the same payload a JSON client gets embedded as spa.booking, the same status,
| and the same private headers.
*/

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

    expect(spaDocumentBootstrap($document)['spa']['booking'] ?? null)->toBe($json->json(), "The embedded payload of {$url} differs from its JSON.");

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

it('renders no Blade view for a browser either', function (): void {
    [, , $slug] = publicFlowSetUp();

    $response = $this->get("/book/{$slug}")->assertOk();

    expect($response->getContent())->toContain('id="app-bootstrap"')
        ->and($response->getContent())->not->toContain('booking-public');
});

it('draws a static header and card and preloads the fonts before the app runs', function (): void {
    [, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('<div id="root"><div class="flex min-h-dvh')
        ->and($html)->toContain('tl-support-background')
        ->and($html)->toContain('data-booking-shell')
        ->and($html)->toContain('tlb-headcard tlb-headcard--ghost')
        ->and($html)->toContain('class="tlb-nav"')
        ->and($html)->toContain('<img src="/Images/Logo-dashboards.svg" alt="" width="98" height="26"')
        ->and($html)->toContain('rel="preload" as="font" type="font/woff2" href="'.asset('fonts/manrope/manrope-latin-wght-normal.woff2').'" crossorigin')
        ->and($html)->not->toContain('ibm-plex-sans-arabic');

    $arabic = $this->get("/book/{$slug}?lang=ar")->assertOk()->getContent();

    expect($arabic)->toContain('ibm-plex-sans-arabic-arabic-400-normal.woff2')
        ->and($arabic)->toContain('dir="rtl"');
});
