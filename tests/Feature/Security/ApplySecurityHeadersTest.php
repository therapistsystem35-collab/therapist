<?php

declare(strict_types=1);

use App\Http\Middleware\ApplySecurityHeaders;
use Illuminate\Http\Request;

it('sets baseline security headers on every response', function (): void {
    $middleware = new ApplySecurityHeaders();
    $request = Request::create('/en/home', 'GET');

    $response = $middleware->handle($request, static fn () => response('ok'));

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('Permissions-Policy'))->toBe('camera=(), microphone=(), geolocation=()')
        ->and($response->headers->get('Strict-Transport-Security'))->toBeNull();
});

it('sets HSTS only in production on secure requests', function (): void {
    $previousEnv = app()->environment();
    app()['env'] = 'production';

    try {
        $middleware = new ApplySecurityHeaders();
        $request = Request::create('https://theralink.cloud/en/home', 'GET');

        $response = $middleware->handle($request, static fn () => response('ok'));

        expect($response->headers->get('Strict-Transport-Security'))
            ->toBe('max-age=31536000; includeSubDomains');
    } finally {
        app()['env'] = $previousEnv;
    }
});

it('does not set HSTS in production on insecure requests', function (): void {
    $previousEnv = app()->environment();
    app()['env'] = 'production';

    try {
        $middleware = new ApplySecurityHeaders();
        $request = Request::create('http://theralink.cloud/en/home', 'GET');

        $response = $middleware->handle($request, static fn () => response('ok'));

        expect($response->headers->get('Strict-Transport-Security'))->toBeNull();
    } finally {
        app()['env'] = $previousEnv;
    }
});
