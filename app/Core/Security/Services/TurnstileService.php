<?php

declare(strict_types=1);

namespace App\Core\Security\Services;

use App\Core\Security\DTO\TurnstileVerificationResult;
use App\Core\Security\Interface\Services\ITurnstileService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class TurnstileService implements ITurnstileService
{
    private const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function verify(string $token, ?string $remoteIp = null): TurnstileVerificationResult
    {
        $payload = [
            'secret' => (string) config('services.turnstile.secret_key'),
            'response' => $token,
        ];

        if ($remoteIp !== null && $remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post(self::VERIFY_URL, $payload);
        } catch (ConnectionException) {
            // Fail closed on network/timeout: reject the request gracefully rather than 500.
            return new TurnstileVerificationResult(success: false, errorCodes: ['connection-error']);
        }

        if (! $response->successful()) {
            return new TurnstileVerificationResult(success: false, errorCodes: ['http-error']);
        }

        /** @var array{success?: bool, error-codes?: list<string>} $body */
        $body = $response->json() ?? [];

        return new TurnstileVerificationResult(
            success: (bool) ($body['success'] ?? false),
            errorCodes: array_values($body['error-codes'] ?? []),
        );
    }
}
