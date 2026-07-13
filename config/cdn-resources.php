<?php

declare(strict_types=1);

/**
 * Pinned third-party CDN assets with Subresource Integrity hashes.
 *
 * Hashes are sha384, computed from the exact bytes served at each URL.
 * Recompute after any version bump:
 *   curl -s "<url>" | openssl dgst -sha384 -binary | openssl base64 -A
 */
return [
    'tabler_icons_webfont' => [
        'url' => 'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css',
        'integrity' => 'sha384-rG3MZZtbU1iSijoKpAkSKZ8rnK/yEgSpCI8+AmIEFlk2KzKk5bk7qWM3VgstuuUg',
        'crossorigin' => 'anonymous',
    ],
];
