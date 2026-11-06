<?php

declare(strict_types=1);

namespace App\Domains\Automation\Clients;

use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Cloud API over the Graph API: POST /{version}/{phone_number_id}/messages with the
 * system user token. The token never reaches a log or an exception message.
 */
final class MetaGraphWhatsAppClient
{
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

        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim((string) config('services.meta_whatsapp.base_url', 'https://graph.facebook.com'), '/'),
            trim((string) config('services.meta_whatsapp.api_version', 'v26.0'), '/'),
            rawurlencode($phoneNumberId),
        );

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(max(1, (int) config('services.meta_whatsapp.timeout', 15)))
                ->post($url, $payload);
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
}
