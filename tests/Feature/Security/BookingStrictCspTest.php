<?php

declare(strict_types=1);

use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/../Domains/Booking/Support/AcceptTestHelpers.php';

// Online booking is a plan lever; these tests exercise the booking flows, so the plan includes it.
beforeEach(fn () => allowOnlineBookingOnEveryPlan());

/**
 * B9: the booking, manage link, /map and /contact pages send an enforced strict CSP, every script tag
 * they emit carries the nonce, and nothing loads from a tracker or any host but the app and Turnstile.
 */
const STRICT_CSP_TRACKERS = ['googletagmanager', 'google-analytics', 'gtag(', 'fbq(', 'connect.facebook', 'plausible', 'clarity.ms', 'hotjar', 'posthog', 'umami', 'segment.com', 'mixpanel'];

function assertStrictCsp(TestResponse $response): void
{
    $policy = (string) $response->headers->get('Content-Security-Policy');
    $html = (string) $response->getContent();

    expect($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse()
        ->and(preg_match("/script-src [^;]*'nonce-([A-Za-z0-9+\/=_-]+)'/", $policy, $match))->toBe(1);

    $nonce = $match[1];
    preg_match('/script-src ([^;]*)/', $policy, $scriptSrc);

    expect($scriptSrc[1])->not->toContain("'unsafe-inline'")->not->toContain("'unsafe-eval'")->not->toContain('*')
        ->and($policy)->toContain("script-src-attr 'none'")
        ->toContain('frame-src https://challenges.cloudflare.com')
        ->toContain("frame-ancestors 'none'")
        ->toContain("form-action 'self'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'none'");

    preg_match_all('/<script\b([^>]*)>/i', $html, $tags);

    foreach ($tags[1] as $attributes) {
        expect($attributes)->toContain('nonce="'.$nonce.'"');

        if (preg_match('/\ssrc="([^"]+)"/', $attributes, $src) === 1) {
            $host = parse_url(html_entity_decode($src[1]), PHP_URL_HOST);
            expect($host)->toBeIn([null, parse_url((string) config('app.url'), PHP_URL_HOST), 'challenges.cloudflare.com']);
        }
    }

    expect(preg_match('/<(?:a|button|img|div|span|form|input|body)\b[^>]*\son[a-z]+=/i', $html))->toBe(0);

    foreach (STRICT_CSP_TRACKERS as $tracker) {
        expect($html)->not->toContain($tracker);
    }
}

it('enforces the strict policy on every step of the public booking flow', function (string $locale): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->withCookie('tl_locale', $locale);

    $landing = $this->get("/book/{$slug}")->assertOk()->assertSee('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false);
    assertStrictCsp($landing);

    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    assertStrictCsp($this->get("/book/{$slug}/location")->assertOk());

    $this->post("/book/{$slug}/location", ['location_id' => TherapistLocation::query()->value('id')]);
    assertStrictCsp($this->get("/book/{$slug}/time")->assertOk());

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $details = $this->get("/book/{$slug}/details")->assertOk();
    assertStrictCsp($details);

    // The details step loads Turnstile from React (lib/auth/useTurnstile.ts): the policy allows its host,
    // and the script takes the request's nonce from the csp-nonce meta.
    $policy = (string) $details->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([A-Za-z0-9+\/=_-]+)'/", $policy, $nonce);
    expect(bookingScreen($details)['turnstile_enabled'])->toBeTrue()
        ->and($policy)->toMatch('#script-src [^;]*https://challenges\.cloudflare\.com#')
        ->and($details->getContent())->toContain('<meta name="csp-nonce" content="'.$nonce[1].'"');

    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    assertStrictCsp($this->get("/book/{$slug}/review")->assertOk());
})->with(['en', 'ar']);

it('enforces the strict policy on the rate limit notice', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.slots_per_ip_per_minute', 1);
    $this->get("/book/{$slug}")->assertOk();

    assertStrictCsp($this->get("/book/{$slug}")->assertStatus(429));
});

it('enforces the strict policy on the manage link pages', function (string $locale): void {
    [$therapist, [$location]] = acceptSetUp();
    $this->withCookie('tl_locale', $locale);
    $request = acceptPending($therapist, $location);
    $token = app(BookingTokenService::class)->forRequest($request->uuid);
    auth()->logout();

    assertStrictCsp($this->get('/booking/'.$token)->assertOk());
    assertStrictCsp($this->get('/booking/'.$token.'/cancel/request')->assertOk());
    assertStrictCsp($this->get('/booking/'.str_repeat('z', 48)));
})->with(['en', 'ar']);

it('enforces the strict policy on the map and contact pages', function (): void {
    assertStrictCsp($this->get('/map/'.str_repeat('a', 22))->assertNotFound());
    assertStrictCsp($this->get('/contact/'.str_repeat('b', 22))->assertNotFound());
});

it('lets the strict policy go report-only when the owner asks for it', function (): void {
    config()->set('csp.strict_report_only', true);

    $response = $this->get('/map/'.str_repeat('a', 22));

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and((string) $response->headers->get('Content-Security-Policy-Report-Only'))->toContain("frame-ancestors 'none'");
});

it('allows the flag images of the phone step and nothing else from outside', function (): void {
    [, , $slug] = publicFlowSetUp();

    $policy = (string) $this->get("/book/{$slug}")->headers->get('Content-Security-Policy');
    preg_match('/img-src ([^;]*)/', $policy, $img);

    expect($img[1])->toBe("'self' data: https://flagcdn.com");
});

it('leaves panel pages on the existing policy', function (): void {
    config()->set('csp.report_only', true);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get('/physio-dashboard/analysis')->assertSuccessful();

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and((string) $response->headers->get('Content-Security-Policy-Report-Only'))->toContain("'nonce-");
});
