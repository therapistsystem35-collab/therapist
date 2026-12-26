<?php

declare(strict_types=1);

namespace App\Core\Render;

use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\Support\LocaleDirection;
use Illuminate\Contracts\Cache\Repository;

/**
 * The last good render of a site page, served when the renderer is down (SitePage).
 *
 * Key: site-stale:{page}:{locale}:{sha1(variant)}, so one locale never answers for the other. Unlike
 * SitePageCache it survives forget() and deploys: an old copy beats an error page. It holds only the
 * renderer output (no nonce, no CSRF token), and SitePage decides what may be stored.
 */
final class SiteStaleStore
{
    public function __construct(
        private readonly Repository $cache,
    ) {}

    public function put(string $page, string $locale, string $variant, RenderedPage $rendered): void
    {
        $key = $this->key($page, $locale, $variant);
        $existing = $this->cache->get($key);
        $deploy = SitePageCache::deployId();

        if (is_array($existing)
            && ($existing['deploy'] ?? null) === $deploy
            && is_int($existing['stored_at'] ?? null)
            && time() - $existing['stored_at'] < (int) config('renderer.site_stale.refresh_seconds', 300)) {
            return;
        }

        $this->cache->put($key, [
            'head' => $rendered->head,
            'body' => $rendered->body,
            'assets' => $rendered->assets,
            'htmlDir' => $rendered->htmlDir,
            'bodyClass' => $rendered->bodyClass,
            'deploy' => $deploy,
            'stored_at' => time(),
        ], max(1, (int) config('renderer.site_stale.ttl', 2592000)));
    }

    /** @return array{page: RenderedPage, age: int, cross_deploy: bool}|null */
    public function get(string $page, string $locale, string $variant): ?array
    {
        $stored = $this->cache->get($this->key($page, $locale, $variant));

        if (! is_array($stored) || ! is_string($stored['head'] ?? null) || ! is_string($stored['body'] ?? null)) {
            return null;
        }

        return [
            'page' => new RenderedPage(
                html: $stored['head'].$stored['body'],
                locale: $locale,
                dir: LocaleDirection::for($locale),
                head: $stored['head'],
                body: $stored['body'],
                assets: is_array($stored['assets'] ?? null) ? array_values(array_filter($stored['assets'], is_string(...))) : [],
                htmlDir: ($stored['htmlDir'] ?? true) !== false,
                bodyClass: is_string($stored['bodyClass'] ?? null) ? $stored['bodyClass'] : null,
            ),
            'age' => is_int($stored['stored_at'] ?? null) ? max(0, time() - $stored['stored_at']) : -1,
            'cross_deploy' => ($stored['deploy'] ?? null) !== SitePageCache::deployId(),
        ];
    }

    public function key(string $page, string $locale, string $variant): string
    {
        return "site-stale:{$page}:{$locale}:".sha1($variant);
    }
}
