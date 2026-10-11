<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The single video URL check, used by the form rules and by {@see ExerciseFieldGuard}:
 * an absolute http(s) URL with a host, at most {@see self::MAX_LENGTH} characters.
 */
final class ExerciseVideoUrl implements ValidationRule
{
    public const MAX_LENGTH = 2048;

    public const MESSAGE = 'Video URL must be a valid URL.';

    public static function isValid(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > self::MAX_LENGTH) {
            return false;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== '';
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(self::MESSAGE);
        }
    }
}
