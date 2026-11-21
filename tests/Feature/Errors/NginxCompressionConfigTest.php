<?php

declare(strict_types=1);

/*
| Every nginx config compresses text responses. Fonts stay out: woff2 is already compressed.
*/

dataset('nginx configs', ['default', 'production', 'staging']);

test('the nginx config gzips text responses', function (string $config): void {
    $conf = (string) file_get_contents(base_path("docker/nginx/{$config}.conf"));

    expect($conf)->toContain('gzip on;')->toContain('gzip_vary on;');
    preg_match('/gzip_types ([^;]+);/', $conf, $match);
    $types = preg_split('/\s+/', trim($match[1] ?? ''));
    foreach (['text/css', 'application/javascript', 'text/javascript', 'application/json', 'application/ld+json', 'application/manifest+json', 'image/svg+xml', 'application/xml', 'text/xml', 'application/rss+xml', 'text/plain'] as $type) {
        expect($types)->toContain($type);
    }
    expect($conf)->not->toContain('font/woff2');
})->with('nginx configs');
