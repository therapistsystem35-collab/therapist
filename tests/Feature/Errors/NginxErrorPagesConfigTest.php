<?php

declare(strict_types=1);

/*
| nginx serves the prerendered error pages (public/build/errors, Track D.3 of
| 8-react-only-frontend-plan.md) for the errors it makes itself: PHP-FPM down or timing out.
| Laravel's own 500/503 must pass through, so fastcgi_intercept_errors stays off.
*/

dataset('nginx configs', ['default', 'production', 'staging']);

test('the nginx config sends its own 5xx errors to the prerendered pages', function (string $config): void {
    $conf = (string) file_get_contents(base_path("docker/nginx/{$config}.conf"));

    expect($conf)->toContain('error_page 500 /build/errors/500.html;')
        ->toContain('error_page 502 504 /build/errors/502.html;')
        ->toContain('error_page 503 /build/errors/503.html;')
        ->toMatch('#location \^~ /build/errors/ \{\s*internal;\s*\}#')
        ->not->toContain('fastcgi_intercept_errors on');
})->with('nginx configs');
