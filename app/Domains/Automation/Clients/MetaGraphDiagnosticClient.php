<?php

declare(strict_types=1);

namespace App\Domains\Automation\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** GET-only Graph reader for whatsapp:diagnose. Credentials never leave request headers. */
final class MetaGraphDiagnosticClient
{
    /**
     * @param  array<string, scalar|array<array-key, scalar>>  $query
     * @return array{ok: bool, http_status: ?int, data: mixed, error: ?array{code: mixed, subcode: mixed, message: string, fbtrace_id: mixed}}
     */
    public function get(string $path, array $query = []): array
    {
        $token = trim((string) config('services.meta_whatsapp.access_token'));

        if ($token === '') {
            return $this->error(null, null, null, 'META_WA_ACCESS_TOKEN is not configured.', null);
        }

        $url = sprintf(
            '%s/%s/%s',
            rtrim((string) config('services.meta_whatsapp.base_url', 'https://graph.facebook.com'), '/'),
            trim((string) config('services.meta_whatsapp.api_version', 'v26.0'), '/'),
            ltrim($path, '/'),
        );

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(max(1, (int) config('services.meta_whatsapp.connect_timeout', 5)))
                ->timeout(max(1, (int) config('services.meta_whatsapp.timeout', 15)))
                ->get($url, $query);
        } catch (ConnectionException) {
            return $this->error(null, null, null, 'Meta Graph API could not be reached.', null);
        }

        if ($response->failed()) {
            $error = $response->json('error');
            $error = is_array($error) ? $error : [];

            return $this->error(
                $response->status(),
                $error['code'] ?? null,
                $error['error_subcode'] ?? null,
                $this->redact(trim((string) ($error['message'] ?? 'no message'))),
                $error['fbtrace_id'] ?? null,
            );
        }

        return [
            'ok' => true,
            'http_status' => $response->status(),
            'data' => $response->json(),
            'error' => null,
        ];
    }

    /** @return array{ok: false, http_status: ?int, data: null, error: array{code: mixed, subcode: mixed, message: string, fbtrace_id: mixed}} */
    private function error(?int $status, mixed $code, mixed $subcode, string $message, mixed $trace): array
    {
        return [
            'ok' => false,
            'http_status' => $status,
            'data' => null,
            'error' => [
                'code' => $code,
                'subcode' => $subcode,
                'message' => $message,
                'fbtrace_id' => $trace,
            ],
        ];
    }

    private function redact(string $message): string
    {
        foreach (['access_token', 'app_secret'] as $key) {
            $secret = (string) config('services.meta_whatsapp.'.$key);
            if ($secret !== '') {
                $message = str_replace($secret, '[REDACTED '.$key.']', $message);
            }
        }

        return $message;
    }
}
