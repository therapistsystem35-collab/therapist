<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domains\Automation\Jobs\ProcessMetaWhatsAppWebhookJob;
use App\Domains\Automation\Support\MetaWebhookPayload;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Meta WhatsApp Cloud API webhook. GET is the one-time subscription check. POST (signature
 * checked by VerifyMetaWebhookSignature) is answered 200 at once; the work runs on the queue.
 */
final class MetaWhatsAppWebhookController
{
    public function verify(Request $request): Response
    {
        // PHP turns "hub.mode" into "hub_mode" when it parses a query string.
        $token = (string) config('services.meta_whatsapp.verify_token');
        $challenge = (string) $request->query('hub_challenge', '');

        if ($request->query('hub_mode') !== 'subscribe'
            || trim($token) === ''
            || ! hash_equals($token, (string) $request->query('hub_verify_token', ''))
            || preg_match('/^[A-Za-z0-9_-]{1,128}$/', $challenge) !== 1) {
            return response('', 403);
        }

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        $events = MetaWebhookPayload::extract(
            is_array($payload) ? $payload : [],
            trim((string) config('services.meta_whatsapp.phone_number_id')),
            trim((string) config('services.meta_whatsapp.waba_id')),
        );

        if ($events['statuses'] !== [] || $events['inbound'] !== [] || $events['account'] !== []) {
            ProcessMetaWhatsAppWebhookJob::dispatch($events['statuses'], $events['inbound'], $events['account']);
        }

        return response('', 200);
    }
}
