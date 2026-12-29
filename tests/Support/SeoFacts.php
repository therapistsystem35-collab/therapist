<?php

declare(strict_types=1);
use Dom\HTMLDocument;

require_once __DIR__.'/Fixtures.php';

/*
| The SEO facts of a public HTML page, read from the raw server HTML before
| any JavaScript runs (R3). Used by MarketingSeoHtmlTest and BlogSeoHtmlTest
| for today's Blade pages and, after tracks B and C, for the React pages.
*/

function seoDocument(string $html): HTMLDocument
{
    return HTMLDocument::createFromString($html, LIBXML_NOERROR);
}

/**
 * @return array{
 *     title: string|null,
 *     description: string|null,
 *     robots: string|null,
 *     canonical: string|null,
 *     hreflang: array<string, string>,
 *     og: array<string, string>,
 *     twitter: array<string, string>,
 *     jsonld_types: list<string>,
 *     h1: string|null,
 * }
 */
function seoFacts(string $html): array
{
    $document = seoDocument($html);

    $meta = static fn (string $selector): ?string => $document->querySelector($selector)?->getAttribute('content');

    $hreflang = [];
    foreach ($document->querySelectorAll('link[rel="alternate"][hreflang]') as $link) {
        $hreflang[(string) $link->getAttribute('hreflang')] = (string) $link->getAttribute('href');
    }
    ksort($hreflang);

    return [
        'title' => ($title = $document->querySelector('head title')) ? collapseWhitespace($title->textContent) : null,
        'description' => $meta('meta[name="description"]'),
        'robots' => $meta('meta[name="robots"]'),
        'canonical' => $document->querySelector('link[rel="canonical"]')?->getAttribute('href'),
        'hreflang' => $hreflang,
        'og' => seoMetaGroup($document, 'meta[property^="og:"]', 'property'),
        'twitter' => seoMetaGroup($document, 'meta[name^="twitter:"]', 'name'),
        'jsonld_types' => seoJsonLdTypes($document),
        'h1' => ($h1 = $document->querySelector('h1')) ? collapseWhitespace($h1->textContent) : null,
    ];
}

/**
 * A repeated property (og:locale:alternate) keeps every value, joined with " | ".
 *
 * @return array<string, string>
 */
function seoMetaGroup(HTMLDocument $document, string $selector, string $keyAttribute): array
{
    $values = [];
    foreach ($document->querySelectorAll($selector) as $tag) {
        $values[(string) $tag->getAttribute($keyAttribute)][] = (string) $tag->getAttribute('content');
    }
    ksort($values);

    return array_map(static fn (array $list): string => implode(' | ', $list), $values);
}

/**
 * @return list<string>
 */
function seoJsonLdTypes(HTMLDocument $document): array
{
    $types = [];

    foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
        $data = json_decode($script->textContent, true, 512, JSON_THROW_ON_ERROR);
        $nodes = isset($data['@graph']) ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);

        foreach ($nodes as $node) {
            foreach ((array) ($node['@type'] ?? []) as $type) {
                $types[] = (string) $type;
            }
        }
    }

    $types = array_values(array_unique($types));
    sort($types);

    return $types;
}

/**
 * The first paragraph of the page body with at least 40 characters: the "known body sentence".
 */
function seoBodySentence(string $html): ?string
{
    $document = seoDocument($html);
    $scope = $document->querySelector('main') ?? $document->body;

    foreach ($scope?->querySelectorAll('p') ?? [] as $paragraph) {
        $text = collapseWhitespace($paragraph->textContent);
        if (mb_strlen($text) >= 40) {
            return $text;
        }
    }

    return null;
}

/**
 * Visible body text of the raw HTML, scripts and styles excluded.
 */
function seoBodyText(string $html): string
{
    $document = seoDocument($html);
    foreach ($document->querySelectorAll('body script, body style, body template') as $node) {
        $node->remove();
    }

    return collapseWhitespace($document->body?->textContent ?? '');
}

/**
 * @return array<string, mixed>
 */
function seoRecord(string $url, int $status, string $html): array
{
    return ['url' => $url, 'status' => $status] + seoFacts($html) + ['body_sentence' => seoBodySentence($html)];
}

/**
 * @param  array<string, mixed>  $fixture
 */
function assertSeoMatchesFixture(int $status, string $html, array $fixture): void
{
    $expected = $fixture;
    unset($expected['url'], $expected['status'], $expected['body_sentence']);

    expect($status)->toBe($fixture['status'])
        ->and(seoFacts($html))->toBe($expected)
        ->and($fixture['h1'])->not->toBeNull()
        ->and($fixture['body_sentence'])->not->toBeNull()
        ->and(seoBodyText($html))->toContain($fixture['body_sentence']);
}
