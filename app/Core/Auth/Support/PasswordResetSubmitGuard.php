<?php

declare(strict_types=1);

namespace App\Core\Auth\Support;

use App\Core\Auth\Exceptions\PasswordResetSubmitRateLimitException;
use Illuminate\Support\Facades\RateLimiter;

final class PasswordResetSubmitGuard
{
    public const int MAX_ATTEMPTS = 5;

    public const int DECAY_SECONDS = 900;

    public const string RATE_LIMIT_MESSAGE = 'Too many reset attempts. Please wait before trying again.';

    /**
     * @throws PasswordResetSubmitRateLimitException
     */
    public static function check(string $email, string $ip): void
    {
        $key = self::key($email, $ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new PasswordResetSubmitRateLimitException(self::RATE_LIMIT_MESSAGE);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);
    }

    public static function clear(string $email, string $ip): void
    {
        RateLimiter::clear(self::key($email, $ip));
    }

    public static function key(string $email, string $ip): string
    {
        $normalizedEmail = strtolower(trim($email));

        return 'password-reset-submit:'.hash('sha256', $normalizedEmail.':'.$ip);
    }
}
