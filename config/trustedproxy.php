<?php

declare(strict_types=1);

/**
 * Proxies whose X-Forwarded-* headers are believed (read by Laravel's TrustProxies middleware).
 *
 * The client IP keys every per-IP limit (booking, contact, login) and the stored ip_hash. Trusting
 * every peer ('*') lets anyone who reaches PHP name their own IP, so only these are trusted:
 *
 * 1. Cloudflare's edge ranges. With the Cloudflare proxy on, Cloudflare appends the visitor's address
 *    to X-Forwarded-For and Traefik on the VPS appends the edge (it must list the same ranges in
 *    forwardedHeaders.trustedIPs, or it overwrites the header with the edge address). Laravel drops
 *    the trusted hops from the right and takes the first address it does not trust: the visitor.
 *    Anything a visitor wrote into the header sits further left and is never read.
 * 2. Private ranges: the peer PHP-FPM sees is the nginx container's own peer (Traefik through the
 *    Docker bridge in production, the Docker gateway locally, 127.0.0.1 in tests). nginx passes
 *    X-Forwarded-For through unchanged (fastcgi_params) and sets REMOTE_ADDR to that peer.
 *
 * Updating the Cloudflare list: compare with https://www.cloudflare.com/ips-v4 and
 * https://www.cloudflare.com/ips-v6 (php artisan config:show trustedproxy prints what is in use) and
 * edit the lists below. Never fetched at runtime. A stale list fails closed: a new edge is not
 * trusted and becomes the client IP, so limits get tighter, never bypassable.
 *
 * TRUSTED_PROXIES (comma list of IPs or CIDRs) replaces the whole list when set, for a host with a
 * different chain. Leave it unset to use the lists below; an empty value never means "trust nobody".
 */
$cloudflare = [
    // https://www.cloudflare.com/ips-v4 (checked 2026-10-31)
    '173.245.48.0/20',
    '103.21.244.0/22',
    '103.22.200.0/22',
    '103.31.4.0/22',
    '141.101.64.0/18',
    '108.162.192.0/18',
    '190.93.240.0/20',
    '188.114.96.0/20',
    '197.234.240.0/22',
    '198.41.128.0/17',
    '162.158.0.0/15',
    '104.16.0.0/13',
    '104.24.0.0/14',
    '172.64.0.0/13',
    '131.0.72.0/22',
    // https://www.cloudflare.com/ips-v6 (checked 2026-10-31)
    '2400:cb00::/32',
    '2606:4700::/32',
    '2803:f800::/32',
    '2405:b500::/32',
    '2405:8100::/32',
    '2a06:98c0::/29',
    '2c0f:f248::/32',
];

$private = [
    '127.0.0.1',
    '::1',
    '10.0.0.0/8',
    '172.16.0.0/12',
    '192.168.0.0/16',
    'fc00::/7',
];

$override = trim((string) env('TRUSTED_PROXIES', ''));

return [

    'cloudflare' => $cloudflare,

    'private' => $private,

    'proxies' => $override !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $override)), static fn (string $proxy): bool => $proxy !== ''))
        : [...$cloudflare, ...$private],

];
