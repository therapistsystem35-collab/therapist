<?php

declare(strict_types=1);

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
| Report mode: today's Blade pages must keep matching. Track B makes it strict
| (the page is not rendered by Blade) after its last page.
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

beforeEach(function (): void {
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

test('records the marketing seo fixtures', function (string $locale, string $page): void {
    $url = "/{$locale}/{$page}";
    $response = $this->get($url);

    writeJsonFixture(
        "tests/Fixtures/seo/marketing/{$locale}/{$page}.json",
        seoRecord($url, $response->getStatusCode(), (string) $response->getContent()),
    );

    expect($response->getStatusCode())->toBe(200);
})->with('marketing pages')->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('marketing page html matches its seo fixture', function (string $locale, string $page): void {
    $fixture = readJsonFixture("tests/Fixtures/seo/marketing/{$locale}/{$page}.json");
    $response = $this->get($fixture['url']);

    assertSeoMatchesFixture($response->getStatusCode(), (string) $response->getContent(), $fixture);
})->with('marketing pages');
