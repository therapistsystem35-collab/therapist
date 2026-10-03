<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies a per-request Content Security Policy header.
 *
 * Starts in report-only mode (config csp.report_only). Nonce is read from
 * Vite::cspNonce() which AssignCspNonce must run before this middleware.
 */
final class ApplyContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $this->shouldApply($request, $response)) {
            return $response;
        }

        $nonce = Vite::cspNonce();

        if ($nonce === null || $nonce === '') {
            return $response;
        }

        $header = config('csp.report_only', true)
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        $response->headers->set($header, $this->buildPolicy($nonce));

        return $response;
    }

    private function shouldApply(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD') && ! $request->isMethod('POST')) {
            return true;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');

        if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/json')) {
            return false;
        }

        // Skip binary downloads / exports
        if (str_contains($contentType, 'application/pdf')
            || str_contains($contentType, 'application/octet-stream')
            || str_contains($contentType, 'text/csv')) {
            return false;
        }

        return true;
    }

    private function buildPolicy(string $nonce): string
    {
        $directives = [
            "default-src 'self'",
            $this->scriptSrc($nonce),
            $this->styleSrc(),
            $this->fontSrc(),
            $this->imgSrc(),
            $this->connectSrc(),
            'frame-src https://challenges.cloudflare.com',
            "frame-ancestors 'self'",
            "script-src-attr 'none'",
        ];

        $reportUri = (string) config('csp.report_uri', '');

        if ($reportUri !== '') {
            $directives[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $directives);
    }

    private function scriptSrc(string $nonce): string
    {
        $sources = [
            "'self'",
            "'nonce-{$nonce}'",
            'https://challenges.cloudflare.com',
            // Livewire 3.8 @script blocks execute via Alpine.evaluate() — requires unsafe-eval.
            "'unsafe-eval'",
        ];

        if (app()->environment('local')) {
            $viteOrigin = (string) config('csp.vite_dev_origin', 'http://localhost:5173');
            $sources[] = $viteOrigin;
        }

        return 'script-src '.implode(' ', $sources);
    }

    private function styleSrc(): string
    {
        $sources = [
            "'self'",
            'https://cdn.jsdelivr.net',
            // Interim tradeoff: widespread inline style="" across panels (see Task 11 recon).
            "'unsafe-inline'",
            'https://fonts.bunny.net',
        ];

        return 'style-src '.implode(' ', $sources);
    }

    private function fontSrc(): string
    {
        // data: covers FullCalendar / icon-font base64 faces used by calendar UI.
        return "font-src 'self' data: https://cdn.jsdelivr.net https://fonts.bunny.net";
    }

    private function imgSrc(): string
    {
        $sources = [
            "'self'",
            'data:',
            'blob:',
        ];

        foreach ((array) config('csp.img_src', []) as $host) {
            if (is_string($host) && $host !== '') {
                $sources[] = $host;
            }
        }

        foreach ((array) config('csp.r2_hosts', []) as $host) {
            if (is_string($host) && $host !== '') {
                $sources[] = 'https://'.$host;
            }
        }

        return 'img-src '.implode(' ', array_unique($sources));
    }

    private function connectSrc(): string
    {
        $sources = [
            "'self'",
            'https://challenges.cloudflare.com',
        ];

        if (app()->environment('local')) {
            $viteOrigin = (string) config('csp.vite_dev_origin', 'http://localhost:5173');
            $sources[] = $viteOrigin;

            $wsOrigin = preg_replace('#^http#', 'ws', $viteOrigin) ?? 'ws://localhost:5173';
            $sources[] = $wsOrigin;

            // Local Reverb container (host 6001 → container 8080; nginx already uses :8080).
            $sources[] = 'http://localhost:6001';
            $sources[] = 'ws://localhost:6001';
            $sources[] = 'http://127.0.0.1:6001';
            $sources[] = 'ws://127.0.0.1:6001';
        }

        return 'connect-src '.implode(' ', $sources);
    }
}
