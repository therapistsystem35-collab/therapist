<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use Illuminate\Support\Facades\RateLimiter;

final class PasswordChangeGuard
{
    public const int MAX_ATTEMPTS = 2;

    public const int DECAY_SECONDS = 3600;

    /**
     * @throws PasswordChangeRateLimitException
     */
    public static function check(int $userId): void
    {
        $key = self::key($userId);

        $allowed = RateLimiter::attempt(
            $key,
            self::MAX_ATTEMPTS,
            fn (): bool => true,
            self::DECAY_SECONDS,
        );

        if (! $allowed) {
            throw new PasswordChangeRateLimitException(
                self::limitExceededMessage($key),
            );
        }
    }

    private static function key(int $userId): string
    {
        return "password-change:user:{$userId}";
    }

    private static function limitExceededMessage(string $key): string
    {
        $seconds = RateLimiter::availableIn($key);

        if ($seconds <= 60) {
            return 'Too many password change attempts. Please try again in about a minute.';
        }

        $minutes = (int) ceil($seconds / 60);

        return "Too many password change attempts. Please try again in about {$minutes} minutes.";
    }
}
