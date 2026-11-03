<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Marketing SEO HTML (R3, Track B)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.2, B.2).
|
| Every marketing URL, in en and ar, returns 200 with the same <head> facts
| (title, description, robots, canonical, hreflang, OG, Twitter, JSON-LD types)
| and the same <h1> as the S0 fixtures in tests/Fixtures/seo/marketing, and its
| known body sentence is in the raw HTML before any JavaScript runs.
|
| Strict since Track B: the pages are React (SitePage), real HTML only from the
| Node renderer, so this runs in the `renderer` group (CI's renderer-contract job).
| The fixtures are the Blade-era output: matching them proves nothing was lost.
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
    $this->withoutVite();
    Cache::flush();
    pinFixtureAppUrl();
});

dataset('marketing pages', function (): array {
    $cases = [];
    foreach (['en', 'ar'] as $locale) {
        foreach (['home', 'about', 'policies', 'contact'] as $page) {
            $cases["{$locale} {$page}"] = [$locale, $page];
        }
    }

    return $cases;
});

test('marketing page html matches its seo fixture', function (string $locale, string $page): void {
    $fixture = readJsonFixture("tests/Fixtures/seo/marketing/{$locale}/{$page}.json");
    $response = $this->get($fixture['url']);

    assertSeoMatchesFixture($response->getStatusCode(), (string) $response->getContent(), $fixture);
})->with('marketing pages')->group('renderer');
