<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Short-lived sidebar unread COUNT cache. Polls stay cheap under multi-tab;
 * mutations must call {@see forget()} so Mark-as-read updates immediately.
 */
final class NotificationUnreadCountCache
{
    public const TTL_SECONDS = 15;

    public static function key(int $userId): string
    {
        return "notifications:sidebar_unread:{$userId}";
    }

    public static function remember(int $userId, callable $resolver): int
    {
        if ($userId <= 0) {
            return 0;
        }

        return (int) Cache::remember(
            self::key($userId),
            self::TTL_SECONDS,
            static fn (): int => (int) $resolver(),
        );
    }

    public static function forget(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        Cache::forget(self::key($userId));
    }

    /**
     * @param  list<int>  $userIds
     */
    public static function forgetMany(array $userIds): void
    {
        foreach (array_unique(array_map(static fn (mixed $id): int => (int) $id, $userIds)) as $userId) {
            self::forget($userId);
        }
    }
}
