<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish;

use App\Domains\Subscriptions\Whish\DTOs\WhishApiResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class WhishPayClient
{
    public function isConfigured(): bool
    {
        return (bool) config('services.whish.enabled')
            && filled(config('services.whish.channel'))
            && filled(config('services.whish.secret'))
            && filled(config('services.whish.website_url'))
            && filled(config('services.whish.base_url'));
    }

    /**
     * @param  array{
     *     amount: string,
     *     currency: string,
     *     invoice?: string,
     *     externalId: string,
     *     successCallbackUrl: string,
     *     failureCallbackUrl: string,
     *     successRedirectUrl: string,
     *     failureRedirectUrl: string,
     * }  $payload
     */
    public function createPayment(array $payload): WhishApiResult
    {
        $this->assertConfigured();

        return $this->postJson('/payment/whish', $payload);
    }

    public function getPaymentStatus(string $externalId, string $currency): WhishApiResult
    {
        $this->assertConfigured();

        return $this->postJson('/payment/collect/status', [
            'currency' => strtoupper($currency),
            'externalId' => $externalId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postJson(string $path, array $payload): WhishApiResult
    {
        $url = rtrim((string) config('services.whish.base_url'), '/').$path;

        try {
            $response = Http::withHeaders($this->headers())
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            return new WhishApiResult(
                ok: false,
                code: 'http.connection',
                data: null,
                dialog: null,
                raw: [],
                httpError: 'Could not reach Whish: '.$exception->getMessage(),
            );
        } catch (RequestException $exception) {
            return new WhishApiResult(
                ok: false,
                code: 'http.request',
                data: null,
                dialog: null,
                raw: [],
                httpError: 'Whish HTTP error: '.$exception->getMessage(),
            );
        }

        $raw = $response->json();
        if (! is_array($raw)) {
            return new WhishApiResult(
                ok: false,
                code: 'http.invalid_json',
                data: null,
                dialog: null,
                raw: ['body' => $response->body(), 'status' => $response->status()],
                httpError: 'Whish returned a non-JSON response (HTTP '.$response->status().').',
            );
        }

        $status = (bool) ($raw['status'] ?? false);
        $code = isset($raw['code']) && $raw['code'] !== null ? (string) $raw['code'] : null;
        $data = isset($raw['data']) && is_array($raw['data']) ? $raw['data'] : (isset($raw['data']) ? ['value' => $raw['data']] : null);
        $dialog = isset($raw['dialog']) && is_array($raw['dialog']) ? $raw['dialog'] : null;

        if ($status === true && $code === null) {
            return new WhishApiResult(
                ok: true,
                code: null,
                data: $data,
                dialog: $dialog,
                raw: $raw,
            );
        }

        $pendingUnknown = $status === false && $code === '500';

        return new WhishApiResult(
            ok: false,
            code: $code,
            data: $data,
            dialog: $dialog,
            raw: $raw,
            pendingUnknown: $pendingUnknown,
            httpError: $response->successful() ? null : 'Whish HTTP '.$response->status(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'channel' => (string) config('services.whish.channel'),
            'secret' => (string) config('services.whish.secret'),
            'websiteUrl' => (string) config('services.whish.website_url'),
            'User-Agent' => (string) config('services.whish.user_agent'),
        ];
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Whish Pay is not configured. Set WHISH_ENABLED and credentials.');
        }
    }
}
