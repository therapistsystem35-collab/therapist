<?php

declare(strict_types=1);

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\SiteDocument;
use App\Core\Render\SitePage;
use App\Core\Render\SitePageCache;
use App\Core\Render\SiteStaleStore;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
| SitePage: server-rendered site pages in the `site`
| host document, cached per page, URL and locale, with no client React.
*/

function sitePageRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

/**
 * A temporary public path holding the given files (path relative to public/ => contents); the manifest
 * and the prerendered pages are read from it. The original path comes back after each test.
 *
 * @param  array<string, string>  $files
 */
function sitePagePublicPath(array $files): string
{
    $directory = sys_get_temp_dir().'/site-page-'.Str::random(12);

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($directory.'/'.$path));
        file_put_contents($directory.'/'.$path, $contents);
    }

    app()->usePublicPath($directory);

    return $directory;
}

function sitePageBody(string $html): string
{
    expect(preg_match('#<body[^>]*>\s*(.*?)\s*</body>#s', $html, $match))->toBe(1);

    return $match[1];
}

beforeEach(function (): void {
    $this->originalPublicPath = public_path();
    Cache::flush();
    $this->withoutVite();

    Route::middleware('web')->get('/_test/site/{locale}', function (string $locale) {
        app()->setLocale($locale);

        return SitePage::make('marketing.test', ['heading' => 'Hello', 'items' => [1, 2]]);
    });
    Route::middleware('web')->get('/{locale}/_test-contact', function (string $locale) {
        app()->setLocale($locale);
        $request = request();

        return SitePage::make('marketing.contact', ['form' => [
            'csrfToken' => csrf_token(),
            'token' => app(ContactFormProtection::class)->issue($request),
            'values' => (object) $request->old(),
            'errors' => (object) [],
            'success' => session('contact_success'),
            'error' => session('contact_error'),
        ]], cache: false);
    })->whereIn('locale', ['en', 'ar']);
    Route::middleware('web')->get('/_test/site-missing', fn () => SitePage::make('errors.404', ['code' => 404], 404));
    Route::middleware('web')->get('/_test/site-error', fn () => SitePage::make('errors.500', ['code' => 500], 500, cache: false));
});

afterEach(function (): void {
    app()->usePublicPath($this->originalPublicPath);
});

it('serves the server-rendered page and its head with no bootstrap, root or hydration script', function (): void {
    $html = (string) $this->get('/_test/site/en')->assertOk()->getContent();

    expect(sitePageBody($html))->toBe(FakeRenderer::payload('marketing.test', ['heading' => 'Hello', 'items' => [1, 2]], 'en'))
        ->and($html)->toContain('<html lang="en" dir="ltr" data-portal="site">')
        ->and($html)->toContain('<title>fake:marketing.test</title>')
        ->and($html)->not->toContain('app-bootstrap')
        ->and($html)->not->toContain('id="root"')
        ->and($html)->not->toContain('csrf-token')
        ->and($html)->not->toContain('entry-client')
        ->and($html)->not->toContain('<!--site-');

    sitePageRenderer()->assertRendered('marketing.test', fn (array $props): bool => $props['heading'] === 'Hello', 'page');
});

it('renders arabic right to left', function (): void {
    $html = (string) $this->get('/_test/site/ar')->assertOk()->getContent();

    expect($html)->toContain('<html lang="ar" dir="rtl" data-portal="site">')
        ->and(sitePageBody($html))->toContain('"locale":"ar"');
});

it('writes the page assets where its head has the assets marker', function (): void {
    $public = sitePagePublicPath([
        'build/manifest.json' => json_encode([
            'resources/js/spa/styles/site/home.css' => ['file' => 'assets/home-AAAA.css', 'isEntry' => true],
            'resources/js/site/enhance/nav.ts' => ['file' => 'assets/nav-BBBB.js', 'isEntry' => true, 'imports' => ['_shared-CCCC.js']],
            '_shared-CCCC.js' => ['file' => 'assets/shared-CCCC.js'],
        ], JSON_THROW_ON_ERROR),
    ]);

    $page = new RenderedPage(
        html: '',
        locale: 'en',
        dir: 'ltr',
        head: '<meta charset="utf-8">'."\n".'<!--site-assets-->'."\n".'<title>x</title>',
        body: '<main></main>',
        assets: ['resources/js/spa/styles/site/home.css', 'resources/js/site/enhance/nav.ts', 'resources/js/spa/styles/site/missing.css'],
    );

    $html = (string) app(SiteDocument::class)->render($page, 'en', 'ltr')->getContent();

    expect($html)->toMatch('#<meta charset="utf-8">\n<link rel="stylesheet" href="[^"]+/build/assets/home-AAAA\.css">\n<link rel="modulepreload" href="[^"]+/build/assets/shared-CCCC\.js">\n<script type="module" src="[^"]+/build/assets/nav-BBBB\.js" nonce="[^"]+"></script>\n<title>x</title>#')
        ->and(substr_count($html, 'rel="stylesheet"'))->toBe(1);

    File::deleteDirectory($public);
});

it('renders once per url and locale until the page is forgotten', function (): void {
    $this->get('/_test/site/en')->assertOk();
    $this->get('/_test/site/en')->assertOk();
    expect(sitePageRenderer()->rendered())->toHaveCount(1);

    $this->get('/_test/site/ar')->assertOk();
    $this->get('/_test/site/en?page=2')->assertOk();
    expect(sitePageRenderer()->rendered())->toHaveCount(3);

    app(SitePageCache::class)->forget('marketing.test');
    $this->get('/_test/site/en')->assertOk();
    $this->get('/_test/site/ar')->assertOk();
    expect(sitePageRenderer()->rendered())->toHaveCount(5);

    app(SitePageCache::class)->forgetUrl('marketing.test', 'en', '/_test/site/en');
    $this->get('/_test/site/en')->assertOk();
    $this->get('/_test/site/ar')->assertOk();
    expect(sitePageRenderer()->rendered())->toHaveCount(6);
});

it('puts the request nonce on every script, head and body, and keeps it out of the cached markup', function (): void {
    $this->get('/_test/site/en')->assertOk();
    $cached = app(SitePageCache::class)->get('marketing.test', 'en', '/_test/site/en');

    expect($cached)->not->toBeNull()
        ->and($cached->head.$cached->body)->not->toContain('nonce')
        ->and($cached->assets)->toBe(['resources/js/spa/styles/site/test.css']);

    app(SitePageCache::class)->put('marketing.test', 'en', '/_test/site/en', new RenderedPage(
        html: '',
        locale: 'en',
        dir: 'ltr',
        head: '<script type="application/ld+json">{}</script>'."\n".'<!--site-assets-->',
        body: '<main><script type="application/ld+json">{}</script></main>',
    ));

    $html = (string) $this->get('/_test/site/en')->assertOk()->getContent();
    preg_match_all('#<script[^>]* nonce="([^"]+)">#', $html, $found);

    expect($found[1])->toHaveCount(2)
        ->and(substr_count($html, '<script'))->toBe(2)
        ->and(sitePageRenderer()->rendered())->toHaveCount(1);
});

it('answers the prerendered 503 when the renderer is down, without caching', function (): void {
    $public = sitePagePublicPath(['build/errors/503.html' => '<!doctype html><title>prerendered 503</title>']);
    sitePageRenderer()->down();

    $response = $this->get('/_test/site/en')->assertStatus(503);

    expect($response->headers->get('Retry-After'))->toBe('60')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $response->getContent())->toBe('<!doctype html><title>prerendered 503</title>')
        ->and(app(SitePageCache::class)->get('marketing.test', 'en', '/_test/site/en'))->toBeNull();

    sitePageRenderer()->down(false);

    $this->get('/_test/site/en')->assertOk();
    expect(sitePageRenderer()->rendered())->toHaveCount(1);

    File::deleteDirectory($public);
});

it('lets an error template throw when the renderer is down, so the original response stays', function (): void {
    sitePageRenderer()->down();

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/_test/site-error'))->toThrow(RendererUnavailableException::class);
});

it('never caches for a signed-in visitor or a non-200 page', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get('/_test/site/en')->assertOk();
    $this->get('/_test/site/en')->assertOk();

    auth()->logout();
    $this->get('/_test/site-missing')->assertNotFound();
    $this->get('/_test/site-missing')->assertNotFound();

    expect(sitePageRenderer()->rendered())->toHaveCount(4);
});

it('serves the last good copy with status 200 and logs it when the renderer is down', function (): void {
    $good = (string) $this->get('/_test/site/en')->assertOk()->getContent();
    app(SitePageCache::class)->forget('marketing.test');
    sitePageRenderer()->down();
    Log::spy();

    $stale = (string) $this->get('/_test/site/en')->assertOk()->getContent();

    expect(sitePageBody($stale))->toBe(sitePageBody($good));
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $message === 'site.render_fallback'
        && $context['page'] === 'marketing.test' && $context['locale'] === 'en'
        && $context['reason'] === 'unavailable' && $context['served'] === 'stale')->once();
});

it('keeps the nonce out of the stored copy and gives the stale page the request nonce', function (): void {
    app(SiteStaleStore::class)->put('marketing.test', 'en', '/_test/site/en', new RenderedPage(
        html: '', locale: 'en', dir: 'ltr', head: '<!--site-assets-->', body: '<script type="application/ld+json">{}</script>',
    ));
    sitePageRenderer()->down();

    $html = (string) $this->get('/_test/site/en')->assertOk()->getContent();

    expect($html)->toMatch('#<script type="application/ld\+json" nonce="[^"]+">#')
        ->and(json_encode(app(SiteStaleStore::class)->get('marketing.test', 'en', '/_test/site/en')))->not->toContain('nonce');
});

it('answers the prerendered 503 with no stored copy, and never mixes locales or urls', function (): void {
    $public = sitePagePublicPath(['build/errors/503.html' => '<!doctype html><title>prerendered 503</title>']);
    $this->get('/_test/site/en')->assertOk();
    sitePageRenderer()->down();

    $this->get('/_test/site/en')->assertOk();
    $this->get('/_test/site/ar')->assertStatus(503)->assertHeader('Retry-After', '60');
    $this->get('/_test/site/en?page=2')->assertStatus(503);

    File::deleteDirectory($public);
});

/** The two per-request values of a rendered contact page: [session CSRF token, one-time form token]. */
function sitePageContactTokens(string $html): array
{
    expect(preg_match('/"csrfToken":"([^"]*)"/', $html, $csrf))->toBe(1)
        ->and(preg_match('/"token":"([^"]*)"/', $html, $token))->toBe(1);

    return [$csrf[1], $token[1]];
}

it('serves the last good contact page when the renderer is down, with fresh form tokens', function (): void {
    [$csrf, $token] = sitePageContactTokens((string) $this->get('/en/_test-contact')->assertOk()->getContent());
    $stored = json_encode(app(SiteStaleStore::class)->get('marketing.contact', 'en', '/en/_test-contact'));

    expect($stored)->not->toContain($token)->and($stored)->not->toContain($csrf)
        ->and($stored)->toContain('__TL_CSRF_TOKEN__')->and($stored)->toContain('__TL_CONTACT_TOKEN__');

    sitePageRenderer()->down();
    $html = (string) $this->get('/en/_test-contact')->assertOk()->getContent();
    [$freshCsrf, $freshToken] = sitePageContactTokens($html);

    expect($freshCsrf)->not->toBe($csrf === $freshCsrf ? '' : '__TL_CSRF_TOKEN__')->not->toBe('')
        ->and($freshToken)->not->toBe($token)->not->toBe('__TL_CONTACT_TOKEN__')
        ->and($html)->not->toContain('__TL_')
        ->and($freshToken)->toContain('.');
});

it('keeps the contact fallback per locale', function (): void {
    $this->get('/en/_test-contact')->assertOk();
    $this->get('/ar/_test-contact')->assertOk();
    sitePageRenderer()->down();

    $en = (string) $this->get('/en/_test-contact')->assertOk()->getContent();
    $ar = (string) $this->get('/ar/_test-contact')->assertOk()->getContent();

    expect($en)->toContain('lang="en"')->and($ar)->toContain('lang="ar"')->toContain('dir="rtl"')
        ->and($ar)->toContain('"locale":"ar"')->and($en)->toContain('"locale":"en"');
});

it('never stores the contact page after a post: flash, errors or old input', function (): void {
    $this->withSession(['contact_success' => 'Thanks'])->get('/en/_test-contact')->assertOk();
    expect(app(SiteStaleStore::class)->get('marketing.contact', 'en', '/en/_test-contact'))->toBeNull();

    $this->flushSession();
    $this->withSession(['_old_input' => ['name' => 'Sam']])->get('/en/_test-contact')->assertOk();
    expect(app(SiteStaleStore::class)->get('marketing.contact', 'en', '/en/_test-contact'))->toBeNull();

    $this->flushSession();
    $this->withSession(['errors' => new Illuminate\Support\ViewErrorBag])->get('/en/_test-contact')->assertOk();
    expect(app(SiteStaleStore::class)->get('marketing.contact', 'en', '/en/_test-contact'))->not->toBeNull();

    $this->flushSession();
    $bag = (new Illuminate\Support\ViewErrorBag)->put('default', new Illuminate\Support\MessageBag(['name' => ['Required']]));
    Cache::flush();
    $this->withSession(['errors' => $bag])->get('/en/_test-contact')->assertOk();
    expect(app(SiteStaleStore::class)->get('marketing.contact', 'en', '/en/_test-contact'))->toBeNull();
});

it('answers the prerendered 503 for a contact request with flash, errors or old input, even with a stored copy', function (): void {
    $this->get('/en/_test-contact')->assertOk();
    sitePageRenderer()->down();

    $this->withSession(['contact_success' => 'Thanks'])->get('/en/_test-contact')->assertStatus(503);
    $this->flushSession();
    $this->withSession(['contact_error' => 'Failed'])->get('/en/_test-contact')->assertStatus(503);
    $this->flushSession();
    $this->withSession(['_old_input' => ['name' => 'Sam']])->get('/en/_test-contact')->assertStatus(503);
    $this->flushSession();
    $this->withSession(['errors' => (new Illuminate\Support\ViewErrorBag)->put('default', new Illuminate\Support\MessageBag(['name' => ['Required']]))])
        ->get('/en/_test-contact')->assertStatus(503);
    $this->flushSession();
    $this->get('/en/_test-contact')->assertOk();
});

it('never stores a page for a signed-in visitor, nor serves one to them', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get('/_test/site/en')->assertOk();
    expect(app(SiteStaleStore::class)->get('marketing.test', 'en', '/_test/site/en'))->toBeNull();

    auth()->logout();
    $this->get('/_test/site/en')->assertOk();
    $this->actingAs(User::factory()->create());
    sitePageRenderer()->down();

    $this->get('/_test/site/en')->assertStatus(503);
});

it('serves a stored error page with its own status, and a cold 404 falls back to the prerendered 404 or the original response', function (): void {
    $this->get('/_test/site-missing')->assertNotFound();
    sitePageRenderer()->down();
    $this->get('/_test/site-missing')->assertNotFound();
    expect(sitePageRenderer()->rendered())->toHaveCount(1);

    Cache::flush();
    $public = sitePagePublicPath(['build/errors/404.html' => '<!doctype html><title>prerendered 404</title>']);
    $this->get('/_test/site-missing')->assertNotFound()->assertSee('prerendered 404', false);

    File::deleteDirectory($public);
    $this->withoutExceptionHandling();
    expect(fn () => $this->get('/_test/site-missing'))->toThrow(RendererUnavailableException::class);
});
