<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\SitePage;
use App\Core\Render\SitePageCache;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/*
| SitePage: server-rendered site pages in the `site`
| host document, cached per page, URL and locale, with a client-rendered fallback.
*/

function sitePageRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

function sitePageRoot(string $html): string
{
    expect(preg_match('#<div id="root">(.*?)</div>\s*</body>#s', $html, $match))->toBe(1);

    return $match[1];
}

beforeEach(function (): void {
    Cache::flush();
    $this->withoutVite();

    Route::middleware('web')->get('/_test/site/{locale}', function (string $locale) {
        app()->setLocale($locale);

        return SitePage::make('marketing.test', ['heading' => 'Hello', 'items' => [1, 2]]);
    });
    Route::middleware('web')->get('/_test/site-missing', fn () => SitePage::make('errors.404', ['code' => 404], 404));
});

it('serves the server-rendered page in the site document with its props for hydration', function (): void {
    $response = $this->get('/_test/site/en')->assertOk();
    $html = (string) $response->getContent();

    expect(sitePageRoot($html))->toBe(FakeRenderer::payload('marketing.test', ['heading' => 'Hello', 'items' => [1, 2]], 'en'))
        ->and($html)->toContain('<html lang="en" dir="ltr" data-portal="site"')
        ->and($html)->not->toContain('<title>')
        ->and(spaDocumentBootstrap($response)['document']['site'])->toBe([
            'page' => 'marketing.test',
            'props' => ['heading' => 'Hello', 'items' => [1, 2]],
            'locale' => 'en',
            'dir' => 'ltr',
            'ssr' => true,
        ])
        ->and(spaDocumentBootstrap($response)['spa'])->toMatchArray(['locale' => 'en', 'dir' => 'ltr', 'panel' => null]);

    sitePageRenderer()->assertRendered('marketing.test', fn (array $props): bool => $props['heading'] === 'Hello', 'page');
});

it('renders arabic right to left', function (): void {
    $html = (string) $this->get('/_test/site/ar')->assertOk()->getContent();

    expect($html)->toContain('<html lang="ar" dir="rtl" data-portal="site"')
        ->and(sitePageRoot($html))->toContain('"locale":"ar"');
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

it('fills the nonce and csrf token per request, outside the cached markup', function (): void {
    $first = (string) $this->get('/_test/site/en')->getContent();
    $cached = app(SitePageCache::class)->get('marketing.test', 'en', '/_test/site/en');

    expect($cached)->not->toBeNull()
        ->and($cached->head.$cached->body)->not->toContain(csrf_token())
        ->and($cached->head.$cached->body)->not->toContain('nonce');

    preg_match_all('#<script\b[^>]*>#i', $first, $scripts);
    expect($scripts[0])->not->toBeEmpty();
    foreach ($scripts[0] as $tag) {
        expect($tag)->toContain('nonce="');
    }
    expect($first)->toContain('<meta name="csrf-token" content="');
});

it('falls back to client rendering when the renderer is down, without caching', function (): void {
    sitePageRenderer()->down();

    $response = $this->get('/_test/site/en')->assertOk();

    expect(sitePageRoot((string) $response->getContent()))->toBe('')
        ->and(spaDocumentBootstrap($response)['document']['site']['ssr'])->toBeFalse()
        ->and(spaDocumentBootstrap($response)['document']['site']['props'])->toBe(['heading' => 'Hello', 'items' => [1, 2]])
        ->and(app(SitePageCache::class)->get('marketing.test', 'en', '/_test/site/en'))->toBeNull();

    sitePageRenderer()->down(false);

    $response = $this->get('/_test/site/en')->assertOk();
    expect(spaDocumentBootstrap($response)['document']['site']['ssr'])->toBeTrue()
        ->and(sitePageRenderer()->rendered())->toHaveCount(1);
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
