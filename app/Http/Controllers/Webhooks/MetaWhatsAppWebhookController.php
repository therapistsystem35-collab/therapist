<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domains\Automation\Jobs\ProcessMetaWhatsAppWebhookJob;
use App\Domains\Automation\Support\MetaWebhookPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
        $configuredId = trim((string) config('services.meta_whatsapp.phone_number_id'));

        if (! is_array($payload)) {
            Log::warning('meta_whatsapp_webhook.dropped', ['reason' => 'malformed_json']);
        }

        $drops = [];
        $events = MetaWebhookPayload::extract(
            is_array($payload) ? $payload : [],
            $configuredId,
            trim((string) config('services.meta_whatsapp.waba_id')),
            $drops,
        );

        foreach ($drops as $drop) {
            // A non-array body is already logged as malformed_json; skip the follow-on wrong_object.
            if (! is_array($payload) && $drop['reason'] === 'wrong_object') {
                continue;
            }

            $context = ['reason' => $drop['reason']];

            if ($drop['reason'] === 'phone_number_id_mismatch') {
                $context['received_phone_number_id'] = $drop['received_phone_number_id'] ?? '';
                $context['configured_phone_number_id_last4'] = substr($configuredId, -4);
            }

            Log::warning('meta_whatsapp_webhook.dropped', $context);
        }

        if ($events['statuses'] !== [] || $events['inbound'] !== [] || $events['account'] !== []) {
            ProcessMetaWhatsAppWebhookJob::dispatch($events['statuses'], $events['inbound'], $events['account']);
        }

        if (is_array($payload) && $drops === []
            && $events['statuses'] === [] && $events['inbound'] === [] && $events['account'] === []) {
            Log::info('meta_whatsapp_webhook.accepted_empty', ['reason' => 'nothing_extractable']);
        }

        return response('', 200);
    }
}
