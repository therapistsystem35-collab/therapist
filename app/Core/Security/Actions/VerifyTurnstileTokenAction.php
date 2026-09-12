<?php

declare(strict_types=1);

namespace App\Core\Security\Actions;

use App\Core\Security\Interface\Services\ITurnstileService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class VerifyTurnstileTokenAction
{
    public const string GENERIC_FAILURE_MESSAGE = 'Unable to verify request. Please try again.';

    /** Emit one warning per IP per window when no token is submitted at all. */
    public const int MISSING_TOKEN_THRESHOLD = 10;

    /** Length of the missing-token counting window (seconds). */
    public const int MISSING_TOKEN_WINDOW_SECONDS = 300;

    public function __construct(
        private readonly ITurnstileService $turnstileService,
    ) {
    }

    public function execute(string $token, ?string $remoteIp = null): void
    {
        $token = trim($token);

        if (app()->environment('testing')) {
            return;
        }

        if ($token === '') {
            // Count tokenless attempts per IP. Log once per window when an IP crosses the
            // threshold — signals a browser-less credential-stuffing script. Never logs
            // the token (there is none), credentials, or any identifying info beyond IP.
            $key   = 'turnstile:missing-token:' . ($remoteIp ?? 'unknown');
            $count = RateLimiter::hit($key, self::MISSING_TOKEN_WINDOW_SECONDS);

            if ($count === self::MISSING_TOKEN_THRESHOLD) {
                Log::warning('turnstile.missing_token_threshold', [
                    'ip'    => $remoteIp,
                    'count' => $count,
                ]);
            }

            throw ValidationException::withMessages([
                'cf-turnstile-response' => [self::GENERIC_FAILURE_MESSAGE],
            ]);
        }

        $result = $this->turnstileService->verify($token, $remoteIp);

        if (! $result->success) {
            // Structured audit log for observability (system_errors). Never log the token or credentials.
            Log::warning('turnstile.verification.failed', [
                'error_codes' => $result->errorCodes,
                'ip'          => $remoteIp,
            ]);

            throw ValidationException::withMessages([
                'cf-turnstile-response' => [self::GENERIC_FAILURE_MESSAGE],
            ]);
        }
    }
}
