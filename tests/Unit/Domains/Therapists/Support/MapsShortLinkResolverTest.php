<?php

declare(strict_types=1);

use App\Domains\Therapists\Support\MapsShortLinkResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

it('follows a short link redirect to the Google Maps URL', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, [
            'Location' => 'https://www.google.com/maps/place/Clinic/@33.89,35.47,17z',
        ]),
    ]);

    $resolved = app(MapsShortLinkResolver::class)->resolve('https://maps.app.goo.gl/AbCdEf123');

    expect($resolved)->toBe('https://www.google.com/maps/place/Clinic/@33.89,35.47,17z');

    // The destination is only read from the header, never fetched.
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://maps.app.goo.gl/'));
});

it('upgrades an http short link to https before requesting it', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 301, [
            'Location' => 'https://maps.google.com/?q=33.89,35.47',
        ]),
    ]);

    app(MapsShortLinkResolver::class)->resolve('http://maps.app.goo.gl/AbCdEf123');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://'));
});

it('follows a goo.gl hop onto maps.app.goo.gl', function (): void {
    Http::fake([
        'https://goo.gl/*' => Http::response('', 302, ['Location' => 'https://maps.app.goo.gl/Next']),
        'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/@33.89,35.47,17z']),
    ]);

    $resolved = app(MapsShortLinkResolver::class)->resolve('https://goo.gl/maps/Old');

    expect($resolved)->toBe('https://www.google.com/maps/@33.89,35.47,17z');
    Http::assertSentCount(2);
});

it('refuses a host outside the allowlist without sending a request', function (string $url): void {
    Http::fake();

    expect(app(MapsShortLinkResolver::class)->resolve($url))->toBeNull();

    Http::assertNothingSent();
})->with([
    'bit.ly' => 'https://bit.ly/3xYz',
    'internal address' => 'http://169.254.169.254/latest/meta-data',
    'lookalike host' => 'https://maps.app.goo.gl.example.com/AbC',
]);

it('stops when a hop leaves the allowlist', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://evil.example.com/next']),
    ]);

    expect(app(MapsShortLinkResolver::class)->resolve('https://maps.app.goo.gl/AbC'))->toBeNull();

    Http::assertSentCount(1);
});

it('stops after the configured number of hops', function (): void {
    config(['services.maps.short_link_redirects' => 2]);

    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://maps.app.goo.gl/loop']),
    ]);

    expect(app(MapsShortLinkResolver::class)->resolve('https://maps.app.goo.gl/AbC'))->toBeNull();

    Http::assertSentCount(2);
});

it('fails quietly when the request times out', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    expect(app(MapsShortLinkResolver::class)->resolve('https://maps.app.goo.gl/Slow'))->toBeNull();
});
