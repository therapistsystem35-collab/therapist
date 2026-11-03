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
| A React page (SitePage) is real HTML only from the Node renderer, so its check
| is in the `renderer` group (CI's renderer-contract job). Pages still on Blade
| keep the default run until Track B moves them.
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

/** Marketing pages already served by SitePage. */
const MARKETING_REACT_PAGES = ['home', 'about', 'policies'];

beforeEach(function (): void {
    Cache::flush();
    pinFixtureAppUrl();
});

/**
 * @param  list<string>  $pages
 * @return array<string, array{string, string}>
 */
function marketingSeoCases(array $pages): array
{
    $cases = [];
    foreach (['en', 'ar'] as $locale) {
        foreach ($pages as $page) {
            $cases["{$locale} {$page}"] = [$locale, $page];
        }
    }

    return $cases;
}

dataset('react marketing pages', fn (): array => marketingSeoCases(MARKETING_REACT_PAGES));

dataset('blade marketing pages', fn (): array => marketingSeoCases(array_values(array_diff(['home', 'policies', 'contact'], MARKETING_REACT_PAGES))));

test('marketing page html matches its seo fixture (blade)', function (string $locale, string $page): void {
    $fixture = readJsonFixture("tests/Fixtures/seo/marketing/{$locale}/{$page}.json");
    $response = $this->get($fixture['url']);

    assertSeoMatchesFixture($response->getStatusCode(), (string) $response->getContent(), $fixture);
})->with('blade marketing pages');

test('marketing page html matches its seo fixture (react)', function (string $locale, string $page): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false]);
    app()->forgetInstance(IRenderer::class);
    $this->withoutVite();

    $fixture = readJsonFixture("tests/Fixtures/seo/marketing/{$locale}/{$page}.json");
    $response = $this->get($fixture['url']);

    assertSeoMatchesFixture($response->getStatusCode(), (string) $response->getContent(), $fixture);
})->with('react marketing pages')->group('renderer');
