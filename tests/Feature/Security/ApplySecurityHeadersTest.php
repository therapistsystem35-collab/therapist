<?php

declare(strict_types=1);

use App\Http\Middleware\ApplySecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

it('sets baseline security headers on every response', function (): void {
    $middleware = new ApplySecurityHeaders;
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
        $middleware = new ApplySecurityHeaders;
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
        $middleware = new ApplySecurityHeaders;
        $request = Request::create('http://theralink.cloud/en/home', 'GET');

        $response = $middleware->handle($request, static fn () => response('ok'));

        expect($response->headers->get('Strict-Transport-Security'))->toBeNull();
    } finally {
        app()['env'] = $previousEnv;
    }
});

it('allows same-origin geolocation only on the physio settings page', function (): void {
    $middleware = new ApplySecurityHeaders;
    $request = Request::create('/physio-dashboard/settings', 'GET');
    $request->setRouteResolver(static function () use ($request) {
        return (new Route('GET', 'physio-dashboard/settings', []))
            ->name('filament.physio.pages.settings')
            ->bind($request);
    });

    $response = $middleware->handle($request, static fn () => response('ok'));

    expect($response->headers->get('Permissions-Policy'))->toBe('camera=(), microphone=(), geolocation=(self)');
});

// ─── Referrer-Policy: online booking review (shared change proof) ───────────

it('keeps strict-origin-when-cross-origin on every route that does not choose its own policy', function (): void {
    $checked = 0;

    foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || str_starts_with($uri, 'book') || str_contains($uri, '_debugbar') || str_contains($uri, 'logout')) {
            continue;
        }

        $response = test()->get('/'.ltrim($uri, '/'));

        expect([$uri => $response->headers->get('Referrer-Policy')])->toBe([$uri => 'strict-origin-when-cross-origin']);
        $checked++;
    }

    expect($checked)->toBeGreaterThan(20);
});

it('gives error pages and flag-off booking routes the default policy, and only booking pages no-referrer', function (): void {
    config()->set('booking.enabled', false);

    test()->get('/this/does/not/exist')->assertNotFound()->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    test()->get('/book/some-slug')->assertNotFound()->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    test()->get('/booking/'.str_repeat('a', 48))->assertNotFound()->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    config()->set('booking.enabled', true);
    test()->withoutVite();

    $landing = test()->get('/book/some-slug');
    expect($landing->headers->all('Referrer-Policy'))->toBe(['no-referrer']);
});

it('is the only code in the application that sets a Referrer-Policy before this middleware runs', function (): void {
    $setters = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php' && stripos((string) file_get_contents($file->getPathname()), 'Referrer-Policy') !== false) {
            $setters[] = str_replace(base_path().'/', '', $file->getPathname());
        }
    }

    sort($setters);
    expect($setters)->toBe(['app/Http/Middleware/ApplySecurityHeaders.php', 'app/Http/Middleware/PrivatePageHeaders.php']);
});

it('keeps a Referrer-Policy the page already chose', function (): void {
    $middleware = new ApplySecurityHeaders;
    $request = Request::create('/map/'.str_repeat('a', 22), 'GET');

    $response = $middleware->handle($request, static fn () => response('ok')->header('Referrer-Policy', 'no-referrer'));

    expect($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
});

it('sends no referrer from the WhatsApp map and contact pages and keeps the default elsewhere', function (): void {
    test()->get('/map/'.str_repeat('a', 22))->assertNotFound()->assertHeader('Referrer-Policy', 'no-referrer');
    test()->get('/contact/'.str_repeat('a', 22))->assertNotFound()->assertHeader('Referrer-Policy', 'no-referrer');
    test()->get('/this/does/not/exist')->assertNotFound()->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});
