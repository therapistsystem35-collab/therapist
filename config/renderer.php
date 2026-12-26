<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Node renderer service
|--------------------------------------------------------------------------
|
| React pages, React Email and PDFs (resources/js/renderer).
| Internal network only; every POST carries X-Renderer-Token.
|
| `fake` swaps in App\Core\Render\Testing\FakeRenderer (default under
| APP_ENV=testing). The `renderer` Pest group sets RENDERER_FAKE=false to
| run against the real container.
|
*/

return [
    'url' => env('RENDERER_URL', 'http://renderer:3100'),

    // Empty means "not deployed here": render calls fail fast and /up skips the renderer check.
    'token' => (string) env('RENDERER_TOKEN', ''),

    'fake' => (bool) env('RENDERER_FAKE', env('APP_ENV') === 'testing'),

    // Seconds. A little above the service's own limits (5 s page/mail, 30 s PDF) so its 504 arrives first.
    'timeouts' => [
        'connect' => 2,
        'page' => 6,
        'mail' => 6,
        'pdf' => 35,
        'health' => 2,
    ],

    // Retried only on a connection error or a 5xx. A site page is not retried (`page_times`): the visitor
    // gets the last good copy instead of waiting; mail and PDF use `times`.
    'retries' => [
        'times' => 2,
        'page_times' => 0,
        'sleep_ms' => 200,
    ],

    'max_inflight' => (int) env('RENDERER_MAX_INFLIGHT', 8),

    'circuit' => [
        'failure_threshold' => 5,
        'open_seconds' => 30,
    ],

    // Seconds a server-rendered site page (App\Core\Render\SitePage) stays cached. SitePageCache::forget()
    // drops a page sooner; a deploy drops every page (the key carries the Vite manifest hash).
    'site_cache_ttl' => (int) env('RENDERER_SITE_CACHE_TTL', 3600),

    // Retry-After (seconds) of the prerendered 503 a site page answers with while the renderer is down.
    'unavailable_retry_after_seconds' => 60,

    // The last good HTML of each site page, kept apart from the cache above (App\Core\Render\SiteStaleStore)
    // and served when the renderer is down. `ttl` seconds it is kept, rewritten at most every `refresh_seconds`.
    'site_stale' => [
        'ttl' => 2592000,
        'refresh_seconds' => 300,
    ],

    // At most one system_errors report per this many seconds while /up sees the renderer degraded.
    'health_report_every_seconds' => 300,
];
