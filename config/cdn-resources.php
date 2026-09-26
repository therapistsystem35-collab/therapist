<?php

declare(strict_types=1);

/**
 * Pinned third-party CDN assets with Subresource Integrity hashes.
 *
 * Product icons use Heroicons (Blade components) — Tabler webfont CDN removed.
 *
 * Hashes are sha384, computed from the exact bytes served at each URL.
 * Recompute after any version bump:
 *   curl -s "<url>" | openssl dgst -sha384 -binary | openssl base64 -A
 *
 * @var array<string, array{url: string, integrity: string, crossorigin: string}>
 */
return [
];
