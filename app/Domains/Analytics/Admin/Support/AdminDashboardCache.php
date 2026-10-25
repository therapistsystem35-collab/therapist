<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

/**
 * Infrastructure cache keys for the Admin Dashboard cards.
 * Observers and Actions bust these after therapist / payment / storage / billing writes.
 */
final class AdminDashboardCache
{
    public const string ATTENTION_STATS_CACHE_KEY = 'admin:dashboard:attention_stats';

    public const string WHATSAPP_24H_CACHE_KEY = 'admin:dashboard:whatsapp_messages_24h';

    public const string RECENT_ACTIVITY_CACHE_PREFIX = 'admin:dashboard:recent_activity:';

    /** @var list<int> */
    public const array RECENT_ACTIVITY_LIMITS = [5, 20];

    public static function forget(): void
    {
        cache()->forget(self::ATTENTION_STATS_CACHE_KEY);
        cache()->forget(self::WHATSAPP_24H_CACHE_KEY);

        foreach (self::RECENT_ACTIVITY_LIMITS as $limit) {
            cache()->forget(self::RECENT_ACTIVITY_CACHE_PREFIX.$limit);
        }
    }
}
