<?php

declare(strict_types=1);

use App\Domains\Therapists\Interface\Support\IGoogleMapsUrlParser;
use App\Domains\Therapists\Support\GoogleMapsUrlParser;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function mapsUrlParser(): IGoogleMapsUrlParser
{
    return app(IGoogleMapsUrlParser::class);
}

it('is bound to the concrete parser in the container', function (): void {
    expect(mapsUrlParser())->toBeInstanceOf(GoogleMapsUrlParser::class);
});

it('extracts coordinates from an @lat,lng path segment', function (): void {
    $parsed = mapsUrlParser()->parse('https://www.google.com/maps/@33.8959203,35.4784300,17z');

    expect($parsed->wasParsed)->toBeTrue()
        ->and($parsed->latitude)->toBe('33.8959203')
        ->and($parsed->longitude)->toBe('35.4784300');
});

it('extracts coordinates from a ?q=lat,lng query', function (): void {
    $parsed = mapsUrlParser()->parse('https://maps.google.com/?q=33.8938,35.4781');

    expect($parsed->wasParsed)->toBeTrue()
        ->and($parsed->latitude)->toBe('33.8938000')
        ->and($parsed->longitude)->toBe('35.4781000');
});

it('round trips the api=1 search URL the resolver generates', function (): void {
    $parsed = mapsUrlParser()->parse('https://www.google.com/maps/search/?api=1&query=-33.8688,151.2093');

    expect($parsed->wasParsed)->toBeTrue()
        ->and($parsed->latitude)->toBe('-33.8688000')
        ->and($parsed->longitude)->toBe('151.2093000');
});

it('prefers the place pin over the viewport centre on a place link', function (): void {
    $url = 'https://www.google.com/maps/place/Clinic/@33.8900000,35.4700000,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d33.8961234!4d35.4812345';

    $parsed = mapsUrlParser()->parse($url);

    expect($parsed->latitude)->toBe('33.8961234')
        ->and($parsed->longitude)->toBe('35.4812345');
});

it('returns an unparsed result for a malformed link without throwing', function (string $url): void {
    $parsed = mapsUrlParser()->parse($url);

    expect($parsed->wasParsed)->toBeFalse()
        ->and($parsed->latitude)->toBeNull()
        ->and($parsed->longitude)->toBeNull();
})->with([
    'place name only' => 'https://maps.google.com/?q=Hamra+Street+Beirut',
    'not a url' => 'not a link at all',
    'broken coordinates' => 'https://www.google.com/maps/@33.89abc,,17z',
    'empty' => '   ',
]);

it('ignores coordinates on a host that is not Google', function (): void {
    $parsed = mapsUrlParser()->parse('https://example.com/?q=33.8938,35.4781');

    expect($parsed->wasParsed)->toBeFalse();
});

it('rejects a coordinate pair outside valid bounds', function (): void {
    $parsed = mapsUrlParser()->parse('https://maps.google.com/?q=95.0,35.4781');

    expect($parsed->wasParsed)->toBeFalse()
        ->and($parsed->latitude)->toBeNull();
});

it('resolves a maps.app.goo.gl short link before extracting', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, [
            'Location' => 'https://www.google.com/maps/place/Clinic/@33.8959203,35.4784300,17z',
        ]),
    ]);

    $parsed = mapsUrlParser()->parse('https://maps.app.goo.gl/AbCdEf123');

    expect($parsed->wasParsed)->toBeTrue()
        ->and($parsed->latitude)->toBe('33.8959203')
        ->and($parsed->longitude)->toBe('35.4784300');
});

it('returns an unparsed result when a short link cannot be resolved', function (): void {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 404),
    ]);

    $parsed = mapsUrlParser()->parse('https://maps.app.goo.gl/Gone');

    expect($parsed->wasParsed)->toBeFalse();
});
