<?php

declare(strict_types=1);

namespace Tests\Browser\Support;

/**
 * Shared URL path helper for browser navigation.
 */
final class BrowserPath
{
    public static function fromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $query = parse_url($url, PHP_URL_QUERY);

        return $query ? $path.'?'.$query : $path;
    }
}
