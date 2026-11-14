<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Meta signs every webhook POST: X-Hub-Signature-256 = "sha256=" + HMAC-SHA256 of the raw body
 * under the app secret (META_APP_SECRET). Anything else is refused before it is parsed.
 */
final class VerifyMetaWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.meta_whatsapp.app_secret');
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if (trim($secret) === '' || ! str_starts_with($header, 'sha256=')) {
            Log::warning('meta_whatsapp_webhook.dropped', [
                'reason' => 'missing_signature',
                'secret_configured' => trim($secret) !== '',
                'header_present' => $header !== '',
            ]);

            return response('', 401);
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, $header)) {
            Log::warning('meta_whatsapp_webhook.dropped', ['reason' => 'invalid_signature']);

            return response('', 401);
        }

        return $next($request);
    }
}
