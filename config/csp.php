<?php

declare(strict_types=1);

/**
 * Content Security Policy configuration.
 *
 * Built per-request with a nonce from AssignCspNonce middleware.
 * Report-only vs enforced mode controlled by CSP_REPORT_ONLY env.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Report-only mode
    |--------------------------------------------------------------------------
    |
    | When true, sends Content-Security-Policy-Report-Only. Flip to false
    | (CSP_REPORT_ONLY=false) only after a clean click-through in report-only.
    |
    */
    'report_only' => env('CSP_REPORT_ONLY', true),

    /*
    |--------------------------------------------------------------------------
    | Strict policy on the public patient pages
    |--------------------------------------------------------------------------
    |
    | Online booking, the manage link and the /map and /contact pages get a
    | strict policy (nonce scripts, no eval) that is enforced from the start.
    | CSP_STRICT_REPORT_ONLY=true sends it report-only instead, as a way back
    | if a browser reports a break. Other pages follow report_only above.
    |
    */
    'strict_report_only' => (bool) env('CSP_STRICT_REPORT_ONLY', false),

    /*
    |--------------------------------------------------------------------------
    | Extra img-src hosts
    |--------------------------------------------------------------------------
    |
    | Beyond 'self', data:, blob:, and R2 hosts. https://flagcdn.com is a
    | deliberate, documented exception for cosmetic phone/nationality flag
    | images only (inputs remain usable if the CDN is unreachable).
    |
    */
    'img_src' => [
        'https://ui-avatars.com',
        'https://flagcdn.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | R2 / document storage host(s) for img-src
    |--------------------------------------------------------------------------
    |
    | Parsed from CLOUDFLARE_R2_ENDPOINT for signed document redirect URLs.
    |
    */
    'r2_hosts' => array_values(array_filter([
        ($endpoint = env('CLOUDFLARE_R2_ENDPOINT')) ? parse_url((string) $endpoint, PHP_URL_HOST) : null,
    ])),

    /*
    |--------------------------------------------------------------------------
    | Vite dev server (local only)
    |--------------------------------------------------------------------------
    */
    'vite_dev_origin' => env('VITE_DEV_ORIGIN', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Violation report endpoint (report-uri)
    |--------------------------------------------------------------------------
    |
    | Browsers POST CSP violation reports here. Keep outside auth; CSRF-exempt.
    |
    */
    'report_uri' => env('CSP_REPORT_URI', '/csp-violation-report'),

];
