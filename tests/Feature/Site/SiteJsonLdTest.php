<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Structured data of every public page (brief E)
|--------------------------------------------------------------------------
|
| Every <script type="application/ld+json"> block must be valid JSON with @context and @type, and
| the Organization block sits in <head> on every page with the approved sameAs links.
|
*/

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false, 'app.url' => 'https://theralink.test']);
    app()->forgetInstance(IRenderer::class);
    Cache::flush();
    $this->withoutVite();
});

/**
 * @return array{head: list<array<string, mixed>>, body: list<array<string, mixed>>}
 */
function siteJsonLdBlocks(string $html): array
{
    [$head, $body] = explode('</head>', $html, 2);
    $parse = static function (string $part): array {
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $part, $matches);

        return array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    };

    return ['head' => $parse($head), 'body' => $parse($body)];
}

it('writes valid JSON-LD with the Organization in the head of every page', function (string $path): void {
    $html = (string) $this->get($path)->assertOk()->getContent();
    $blocks = siteJsonLdBlocks($html);

    expect($blocks['head'])->not->toBeEmpty();

    foreach ([...$blocks['head'], ...$blocks['body']] as $block) {
        expect($block['@context'] ?? null)->toBe('https://schema.org')
            ->and($block['@type'] ?? '')->toBeString()->not->toBe('');
    }

    $organization = collect($blocks['head'])->firstWhere('@type', 'Organization');

    expect($organization)->not->toBeNull()
        ->and($organization['sameAs'])->toContain('https://www.facebook.com/theralink.lb', 'https://www.instagram.com/theralink.lb');
})->with([
    '/en/home', '/ar/home', '/en/about', '/ar/about', '/en/policies', '/ar/policies', '/en/contact', '/ar/contact', '/en/blog',
])->group('renderer');

it('keeps the Home structured data: production description, the WebSite block, and FAQPage in the body', function (): void {
    foreach (['en', 'ar'] as $locale) {
        $blocks = siteJsonLdBlocks((string) $this->get("/{$locale}/home")->assertOk()->getContent());

        expect(collect($blocks['head'])->pluck('@type')->all())->toBe(['SoftwareApplication', 'Organization', 'WebSite'])
            ->and(collect($blocks['head'])->firstWhere('@type', 'SoftwareApplication')['description'])->toBe(__('site.seo.schema_description', [], $locale))
            ->and(collect($blocks['body'])->pluck('@type')->all())->toContain('FAQPage');
    }
})->group('renderer');
