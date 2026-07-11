<?php

declare(strict_types=1);

namespace App\Core\Security\Actions;

use App\Core\Security\Interface\Services\ITurnstileService;
use Illuminate\Validation\ValidationException;

final class VerifyTurnstileTokenAction
{
    public const string GENERIC_FAILURE_MESSAGE = 'Unable to verify request. Please try again.';

    public function __construct(
        private readonly ITurnstileService $turnstileService,
    ) {
    }

    public function execute(string $token, ?string $remoteIp = null): void
    {
        $token = trim($token);

        if ($token === '') {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => [self::GENERIC_FAILURE_MESSAGE],
            ]);
        }

        $result = $this->turnstileService->verify($token, $remoteIp);

        if (! $result->success) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => [self::GENERIC_FAILURE_MESSAGE],
            ]);
        }
    }
}
