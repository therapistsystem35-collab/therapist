<?php

declare(strict_types=1);

dataset('nginx configs', ['default', 'production', 'staging']);

test('the nginx sitemap location reaches Laravel', function (string $config): void {
    $conf = (string) file_get_contents(base_path("docker/nginx/{$config}.conf"));

    expect($conf)->toMatch('#location = /sitemap\.xml \{[^}]*try_files \$uri /index\.php\?\$query_string;#');
})->with('nginx configs');
