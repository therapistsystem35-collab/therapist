<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Short-lived admin contact-submissions unviewed COUNT for the sidebar badge.
 */
final class ContactUnviewedCountCache
{
    public const TTL_SECONDS = 15;

    public const KEY = 'contact_submissions:unviewed_count';

    public static function remember(callable $resolver): int
    {
        return (int) Cache::remember(
            self::KEY,
            self::TTL_SECONDS,
            static fn (): int => (int) $resolver(),
        );
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
