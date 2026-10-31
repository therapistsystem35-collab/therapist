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
 *
 * The public patient pages (online booking, the manage link, the /map and /contact pages behind
 * WhatsApp buttons) get a strict policy instead, enforced (config csp.strict_report_only): scripts
 * only from the app and Turnstile and inline only with the nonce, no eval, no plugins, no framing,
 * forms only to the app. They run no Alpine or Livewire, so they need no 'unsafe-eval'.
 */
final class ApplyContentSecurityPolicy
{
    /**
     * Route names that get the strict policy.
     */
    private const array STRICT_ROUTES = ['booking.public.*', 'booking.manage.*', 'appointment-links.*'];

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

        if ($request->route()?->named(...self::STRICT_ROUTES)) {
            $header = config('csp.strict_report_only', false) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $response->headers->set($header, $this->buildStrictPolicy($nonce));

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

    /**
     * Only what the booking, manage, /map and /contact pages load: the app's own files (Vite build,
     * fonts, therapist photos), Cloudflare Turnstile (its script, its frame, its calls) and the
     * flagcdn country flags of the phone step. wa.me, tel: and map links are plain links.
     */
    private function buildStrictPolicy(string $nonce): string
    {
        $own = array_values(array_unique(array_filter(["'self'", $this->assetOrigin(), ...$this->localDevOrigins()])));
        $flags = array_values(array_filter((array) config('csp.img_src', []), static fn (mixed $host): bool => $host === 'https://flagcdn.com'));

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', [...$own, "'nonce-{$nonce}'", 'https://challenges.cloudflare.com']),
            "script-src-attr 'none'",
            // Inline style attributes stay allowed (Turnstile and the Vite dev server set them); a nonce
            // would switch 'unsafe-inline' off. Scripts are the strict part.
            'style-src '.implode(' ', [...$own, "'unsafe-inline'"]),
            'font-src '.implode(' ', $own),
            'img-src '.implode(' ', [...$own, 'data:', ...$flags]),
            'connect-src '.implode(' ', [...$own, 'https://challenges.cloudflare.com', ...$this->localDevSockets()]),
            'frame-src https://challenges.cloudflare.com',
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'none'",
            "object-src 'none'",
        ];

        $reportUri = (string) config('csp.report_uri', '');

        if ($reportUri !== '') {
            $directives[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $directives);
    }

    /**
     * The ASSET_URL origin when assets come from another host, else null.
     */
    private function assetOrigin(): ?string
    {
        $url = (string) config('app.asset_url', '');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($scheme) || ! is_string($host)) {
            return null;
        }

        $port = parse_url($url, PHP_URL_PORT);

        return $scheme.'://'.$host.(is_int($port) ? ':'.$port : '');
    }

    /**
     * @return list<string>
     */
    private function localDevOrigins(): array
    {
        return app()->environment('local') ? [(string) config('csp.vite_dev_origin', 'http://localhost:5173')] : [];
    }

    /**
     * @return list<string>
     */
    private function localDevSockets(): array
    {
        return array_map(static fn (string $origin): string => preg_replace('#^http#', 'ws', $origin) ?? $origin, $this->localDevOrigins());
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
