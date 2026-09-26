<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Expands a Google Maps short link by reading redirect headers one hop at a
 * time. Only allowlisted hosts are ever requested, and every hop is re-checked,
 * so a pasted URL cannot steer the server at an arbitrary host.
 */
final class MapsShortLinkResolver
{
    /** Hosts we are willing to send a request to. */
    private const SHORT_LINK_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

    public static function isShortLink(string $url): bool
    {
        $host = self::hostOf($url);

        return $host !== null && in_array($host, self::SHORT_LINK_HOSTS, true);
    }

    public static function isGoogleHost(?string $host): bool
    {
        return $host !== null
            && preg_match('/(^|\.)google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host) === 1;
    }

    /**
     * The first Google Maps URL the short link redirects to, or null on any
     * failure: non-allowlisted host, timeout, missing header, too many hops.
     */
    public function resolve(string $url): ?string
    {
        if (! self::isShortLink($url)) {
            return null;
        }

        $current = $this->forceHttps($url);
        $maxHops = max(1, (int) config('services.maps.short_link_redirects', 3));
        $timeout = max(1, (int) config('services.maps.short_link_timeout', 3));

        try {
            for ($hop = 0; $hop < $maxHops; $hop++) {
                $response = Http::withoutRedirecting()
                    ->connectTimeout($timeout)
                    ->timeout($timeout)
                    ->get($current);

                $location = trim((string) $response->header('Location'));

                if (! $response->redirect() || $location === '') {
                    return null;
                }

                $next = $this->absolutise($location, $current);
                $nextHost = self::hostOf($next);

                if (self::isGoogleHost($nextHost)) {
                    return $next;
                }

                if (! self::isShortLink($next)) {
                    return null;
                }

                $current = $this->forceHttps($next);
            }
        } catch (Throwable $e) {
            Log::debug('Maps short link resolution failed', [
                'host' => self::hostOf($url),
                'exception' => $e::class,
            ]);
        }

        return null;
    }

    private static function hostOf(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    private function forceHttps(string $url): string
    {
        return (string) preg_replace('#^http://#i', 'https://', trim($url));
    }

    private function absolutise(string $location, string $base): string
    {
        if (! str_starts_with($location, '/')) {
            return $location;
        }

        $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';
        $host = parse_url($base, PHP_URL_HOST) ?: '';

        return $scheme.'://'.$host.$location;
    }
}
