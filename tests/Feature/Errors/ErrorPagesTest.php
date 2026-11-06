<?php

declare(strict_types=1);

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\MaintenanceModeManager;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
|--------------------------------------------------------------------------
| HTML error pages
|--------------------------------------------------------------------------
|
| App\Http\Errors\ErrorPageResponder: 400/401/402/403/404/405/410/413/419/429 are the React page errors.{code}
| (SitePage); other 5xx are public/build/errors/{500|503}.html; JSON, redirects and the debug
| page are untouched.
|
*/

function errorPagesRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

function errorPageRoot(string $html): string
{
    expect(preg_match('#<div id="root">(.*?)</div>\s*</body>#s', $html, $match))->toBe(1);

    return $match[1];
}

/**
 * Writes public/build/errors/{code}.html for one test and puts back whatever was there.
 */
function withPrerenderedErrorPage(string $code, string $html, Closure $test): void
{
    $path = public_path("build/errors/{$code}.html");
    $previous = is_file($path) ? (string) file_get_contents($path) : null;
    @mkdir(dirname($path), 0775, true);
    file_put_contents($path, $html);

    try {
        $test();
    } finally {
        $previous === null ? @unlink($path) : file_put_contents($path, $previous);
    }
}

beforeEach(function (): void {
    $this->withoutVite();

    Route::middleware('web')->get('/_test/abort/{status}', function (string $status) {
        abort((int) $status, '', (int) $status === 429 ? ['Retry-After' => '30'] : []);
    });
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('boom'));
    Route::middleware('web')->post('/_test/validate', fn (Request $request) => $request->validate(['name' => 'required']));
    Route::middleware('web')->get('/_test/maintenance', fn () => throw new HttpException(503, 'Service Unavailable', null, ['Retry-After' => '60']));
});

it('renders an unknown URL as the React 404 page for a guest', function (): void {
    $response = $this->get('/definitely-not-a-page')->assertNotFound();

    expect((string) $response->getContent())->toContain('data-portal="site"')
        ->and(spaDocumentBootstrap($response)['document']['site']['page'])->toBe('errors.404');

    errorPagesRenderer()->assertRendered('errors.404', fn (array $props): bool => $props['code'] === '404'
        && $props['signedIn'] === false
        && $props['homePath'] === null
        && $props['csrfToken'] === null
        && $props['loginUrl'] === url('/login')
        && $props['currentUrl'] === url('/definitely-not-a-page'), 'page');
});

it('renders each client error status as its own page with that status', function (int $status): void {
    $this->get("/_test/abort/{$status}")->assertStatus($status);

    errorPagesRenderer()->assertRendered("errors.{$status}", fn (array $props): bool => $props['code'] === (string) $status, 'page');
})->with([400, 401, 402, 403, 404, 405, 410, 413, 419, 429]);

it('keeps the headers of the original error response', function (): void {
    $this->get('/_test/abort/429')->assertStatus(429)->assertHeader('Retry-After', '30');
});

it('gives a signed-in user the dashboard and sign-out on a 403', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

    $this->actingAs($admin)->get('/_test/abort/403')->assertForbidden();

    errorPagesRenderer()->assertRendered('errors.403', fn (array $props): bool => $props['signedIn'] === true
        && $props['homePath'] === url('/admin-dashboard')
        && $props['logoutUrl'] === route('logout')
        && is_string($props['csrfToken']) && $props['csrfToken'] !== '', 'page');
});

it('leaves an error page the app built itself alone', function (): void {
    Route::middleware('web')->get('/_test/own-429', fn () => throw new HttpResponseException(
        response('<!DOCTYPE html><html><body><h1>Our own 429</h1></body></html>', 429, ['Content-Type' => 'text/html; charset=UTF-8']),
    ));

    $this->get('/_test/own-429')->assertStatus(429)->assertSee('Our own 429', false);

    errorPagesRenderer()->assertNothingRendered();
});

it('leaves JSON errors and validation redirects alone', function (): void {
    $this->getJson('/_test/abort/404')->assertNotFound()->assertJsonStructure(['message']);
    $this->getJson('/definitely-not-a-page')->assertNotFound()->assertJsonStructure(['message']);
    $this->post('/_test/validate', [])->assertRedirect()->assertSessionHasErrors('name');

    errorPagesRenderer()->assertNothingRendered();
});

it('serves the prerendered 500 page as it is when debug is off', function (): void {
    config(['app.debug' => false]);
    $page = '<html><head><style>h1{color:red}</style></head><body><h1>Prerendered 500</h1></body></html>';

    withPrerenderedErrorPage('500', $page, function () use ($page): void {
        expect((string) $this->get('/_test/boom')->assertStatus(500)->getContent())->toBe($page);
    });

    errorPagesRenderer()->assertNothingRendered();
});

it('keeps the debug page when debug is on', function (): void {
    config(['app.debug' => true]);
    // Built at runtime: the debug page prints this file's source lines.
    $marker = strrev('egap-dereneerp-tset');
    // Without this, the debug page's stack trace shows the marker as a call argument.
    $ignoreArgs = ini_set('zend.exception_ignore_args', '1');

    try {
        withPrerenderedErrorPage('500', "<h1>{$marker}</h1>", function () use ($marker): void {
            expect((string) $this->get('/_test/boom')->assertStatus(500)->getContent())->not->toContain($marker);
        });
    } finally {
        ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
    }
});

it('serves the prerendered 503 page for a 503 and in maintenance mode', function (): void {
    config(['app.debug' => false, 'app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app(MaintenanceModeManager::class)->forgetDrivers();
    app()->forgetInstance(\Illuminate\Contracts\Foundation\MaintenanceMode::class);

    withPrerenderedErrorPage('503', '<h1>Back soon</h1>', function (): void {
        $this->get('/_test/maintenance')->assertStatus(503)->assertSee('Back soon', false)->assertHeader('Retry-After', '60');

        app()->maintenanceMode()->activate(['retry' => 60, 'status' => 503]);

        try {
            $this->get('/en/home')->assertStatus(503)->assertSee('Back soon', false);
        } finally {
            app()->maintenanceMode()->deactivate();
        }
    });
});

it('leaves the 5xx response alone when there is no build', function (): void {
    config(['app.debug' => false]);
    $path = public_path('build/errors/503.html');
    $previous = is_file($path) ? (string) file_get_contents($path) : null;
    @unlink($path);

    try {
        expect((string) $this->get('/_test/maintenance')->assertStatus(503)->getContent())->not->toBe('');
    } finally {
        if ($previous !== null) {
            file_put_contents($path, $previous);
        }
    }
});

it('still answers a 404 when the renderer is down, rendered in the browser', function (): void {
    errorPagesRenderer()->down();

    $response = $this->get('/definitely-not-a-page')->assertNotFound();

    expect(errorPageRoot((string) $response->getContent()))->toBe('')
        ->and(spaDocumentBootstrap($response)['document']['site']['ssr'])->toBeFalse();
});

it('sends the original response when the error page itself fails', function (): void {
    app()->instance(IRenderer::class, new class implements IRenderer
    {
        public function page(string $template, array $props, string $locale): RenderedPage
        {
            throw new RendererException('schema mismatch');
        }

        public function mail(string $template, array $props, string $locale): RenderedMail
        {
            throw new RendererException('unused');
        }

        public function pdf(string $template, array $props, string $locale): string
        {
            throw new RendererException('unused');
        }

        public function fixture(string $kind, string $template): array
        {
            return [];
        }

        public function health(): RendererHealth
        {
            return new RendererHealth(reachable: true);
        }
    });

    $this->get('/definitely-not-a-page')->assertNotFound();
});
