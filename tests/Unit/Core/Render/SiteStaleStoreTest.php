<?php

declare(strict_types=1);

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\SiteStaleStore;
use Illuminate\Support\Facades\Cache;

function staleStorePage(string $body): RenderedPage
{
    return new RenderedPage(html: '', locale: 'en', dir: 'ltr', head: '<title>x</title>', body: $body, assets: ['a.css'], htmlDir: false, bodyClass: 'c');
}

beforeEach(fn () => Cache::flush());

it('returns what it stored, per page, locale and variant', function (): void {
    $store = app(SiteStaleStore::class);
    $store->put('marketing.home', 'en', '/en', staleStorePage('en'));

    $found = $store->get('marketing.home', 'en', '/en');

    expect($found['page']->body)->toBe('en')
        ->and($found['page']->assets)->toBe(['a.css'])
        ->and($found['page']->htmlDir)->toBeFalse()
        ->and($found['page']->bodyClass)->toBe('c')
        ->and($found['age'])->toBe(0)
        ->and($found['cross_deploy'])->toBeFalse()
        ->and($store->get('marketing.home', 'ar', '/en'))->toBeNull()
        ->and($store->get('marketing.home', 'en', '/en?page=2'))->toBeNull()
        ->and($store->get('marketing.about', 'en', '/en'))->toBeNull();
});

it('rewrites only after the refresh interval', function (): void {
    $store = app(SiteStaleStore::class);
    $store->put('p', 'en', 'v', staleStorePage('one'));
    $store->put('p', 'en', 'v', staleStorePage('two'));

    expect($store->get('p', 'en', 'v')['page']->body)->toBe('one');

    config(['renderer.site_stale.refresh_seconds' => 0]);
    $store->put('p', 'en', 'v', staleStorePage('three'));

    expect($store->get('p', 'en', 'v')['page']->body)->toBe('three');
});

it('ignores a malformed entry', function (): void {
    Cache::put(app(SiteStaleStore::class)->key('p', 'en', 'v'), ['head' => 1]);

    expect(app(SiteStaleStore::class)->get('p', 'en', 'v'))->toBeNull();
});
