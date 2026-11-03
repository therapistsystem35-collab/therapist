<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Support\LocaleDirection;
use Illuminate\Contracts\Cache\Repository;

/**
 * Server-rendered site HTML (head + body only; per-request data is added by SitePage).
 *
 * Key: site:{page}:v{version}:{locale}:{sha1(url)}:{deploy}. forget($page) bumps the page's
 * version, so every URL of that page re-renders at once and the old entries expire by TTL.
 * The deploy part is the Vite manifest hash: a deploy never serves markup for old assets.
 *
 * Cache contract: Track B forgets its home page when a plan changes; Track C forgets the
 * blog pages when a post or category is saved, published or deleted.
 */
final class SitePageCache
{
    private static ?string $deployId = null;

    public function __construct(
        private readonly Repository $cache,
    ) {}

    public function get(string $page, string $locale, string $url): ?RenderedPage
    {
        $cached = $this->cache->get($this->key($page, $locale, $url));

        if (! is_array($cached) || ! is_string($cached['head'] ?? null) || ! is_string($cached['body'] ?? null)) {
            return null;
        }

        return new RenderedPage(
            html: $cached['head'].$cached['body'],
            locale: $locale,
            dir: LocaleDirection::for($locale),
            head: $cached['head'],
            body: $cached['body'],
        );
    }

    public function put(string $page, string $locale, string $url, RenderedPage $rendered): void
    {
        $this->cache->put(
            $this->key($page, $locale, $url),
            ['head' => $rendered->head, 'body' => $rendered->body],
            max(1, (int) config('renderer.site_cache_ttl', 3600)),
        );
    }

    /** Every URL and locale of one page template renders again on its next request. */
    public function forget(string $page): void
    {
        $key = $this->versionKey($page);
        $this->cache->add($key, 1);
        $this->cache->increment($key);
    }

    public function forgetUrl(string $page, string $locale, string $url): void
    {
        $this->cache->forget($this->key($page, $locale, $url));
    }

    public function key(string $page, string $locale, string $url): string
    {
        $version = (int) $this->cache->get($this->versionKey($page), 1);

        return "site:{$page}:v{$version}:{$locale}:".sha1($url).':'.self::deployId();
    }

    private function versionKey(string $page): string
    {
        return "site:{$page}:version";
    }

    private static function deployId(): string
    {
        if (self::$deployId === null) {
            $manifest = public_path('build/manifest.json');
            self::$deployId = is_file($manifest) ? substr((string) md5_file($manifest), 0, 12) : 'dev';
        }

        return self::$deployId;
    }
}
