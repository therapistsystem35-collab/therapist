<?php

declare(strict_types=1);

namespace App\Domains\Automation\Clients;

use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Cloud API over the Graph API: POST /{version}/{phone_number_id}/messages with the
 * system user token, GET /{version}/{waba_id}/message_templates to read the approved templates,
 * and GET /{version}/{phone_number_id}?fields=quality_rating for the quality rating. The token
 * never reaches a log or an exception message.
 */
final class MetaGraphWhatsAppClient
{
    private const int MAX_TEMPLATE_PAGES = 20;

    /**
     * Posts a prepared /messages payload and returns the WhatsApp message id (wamid).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws MetaWhatsAppApiException
     */
    public function sendTemplate(array $payload): string
    {
        return $this->post($payload);
    }

    /**
     * Free-form text. Only allowed inside the 24 hour window the recipient opened.
     *
     * @throws MetaWhatsAppApiException
     */
    public function sendText(string $toDigits, string $body): string
    {
        return $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $toDigits,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ]);
    }

    public function messageTemplates(): array
    {
        $token = trim((string) config('services.meta_whatsapp.access_token'));
        $wabaId = trim((string) config('services.meta_whatsapp.waba_id'));

        if ($token === '' || $wabaId === '') {
            throw new MetaWhatsAppApiException('Meta WhatsApp is not configured: set META_WA_ACCESS_TOKEN and META_WA_WABA_ID.');
        }

        $url = $this->graphUrl(rawurlencode($wabaId).'/message_templates');
        $query = ['fields' => 'name,status,language,components', 'limit' => 100];
        $templates = [];

        // Graph pages with an absolute "next" URL. The cap only stops a paging loop.
        for ($page = 0; $page < self::MAX_TEMPLATE_PAGES && $url !== null; $page++) {
            try {
                $response = $this->request($token)->get($url, $query);
            } catch (ConnectionException $e) {
                // The message would carry the URL, and a "next" URL can carry the token.
                throw new MetaWhatsAppApiException('Meta Graph API could not be reached.', previous: $e);
            }

            if ($response->failed()) {
                $error = $response->json('error');

                throw MetaWhatsAppApiException::fromGraphError($response->status(), is_array($error) ? $error : []);
            }

            foreach ((array) $response->json('data', []) as $template) {
                if (is_array($template)) {
                    $templates[] = $template;
                }
            }

            $next = $response->json('paging.next');
            $url = is_string($next) && $next !== '' ? $next : null;
            $query = [];
        }

        return $templates;
    }

    public function phoneNumberQuality(): ?string
    {
        $token = trim((string) config('services.meta_whatsapp.access_token'));
        $phoneNumberId = trim((string) config('services.meta_whatsapp.phone_number_id'));

        if ($token === '' || $phoneNumberId === '') {
            throw new MetaWhatsAppApiException('Meta WhatsApp is not configured: set META_WA_ACCESS_TOKEN and META_WA_PHONE_NUMBER_ID.');
        }

        try {
            $response = $this->request($token)->get($this->graphUrl(rawurlencode($phoneNumberId)), ['fields' => 'quality_rating']);
        } catch (ConnectionException $e) {
            throw new MetaWhatsAppApiException('Meta Graph API could not be reached.', previous: $e);
        }

        if ($response->failed()) {
            $error = $response->json('error');

            throw MetaWhatsAppApiException::fromGraphError($response->status(), is_array($error) ? $error : []);
        }

        $rating = $response->json('quality_rating');

        return is_string($rating) && trim($rating) !== '' ? strtoupper(trim($rating)) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(array $payload): string
    {
        $token = trim((string) config('services.meta_whatsapp.access_token'));
        $phoneNumberId = trim((string) config('services.meta_whatsapp.phone_number_id'));

        if ($token === '' || $phoneNumberId === '') {
            throw new MetaWhatsAppApiException('Meta WhatsApp is not configured: set META_WA_ACCESS_TOKEN and META_WA_PHONE_NUMBER_ID.');
        }

        $url = $this->graphUrl(rawurlencode($phoneNumberId).'/messages');

        try {
            $response = $this->request($token)->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new MetaWhatsAppApiException('Meta Graph API could not be reached: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $error = $response->json('error');

            throw MetaWhatsAppApiException::fromGraphError($response->status(), is_array($error) ? $error : []);
        }

        $id = $response->json('messages.0.id');

        if (! is_string($id) || $id === '') {
            throw new MetaWhatsAppApiException('Meta Graph API accepted the call but returned no message id.', httpStatus: $response->status());
        }

        return $id;
    }

    private function graphUrl(string $path): string
    {
        return sprintf(
            '%s/%s/%s',
            rtrim((string) config('services.meta_whatsapp.base_url', 'https://graph.facebook.com'), '/'),
            trim((string) config('services.meta_whatsapp.api_version', 'v26.0'), '/'),
            $path,
        );
    }

    private function request(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(max(1, (int) config('services.meta_whatsapp.connect_timeout', 5)))
            ->timeout(max(1, (int) config('services.meta_whatsapp.timeout', 15)));
    }
}
