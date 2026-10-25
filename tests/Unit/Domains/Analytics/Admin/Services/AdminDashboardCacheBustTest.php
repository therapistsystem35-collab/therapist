<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use Illuminate\Support\Facades\Cache;

it('forgets the three Admin Dashboard TTL keys', function (): void {
    Cache::put(AdminDashboardService::ATTENTION_STATS_CACHE_KEY, ['x' => 1], 60);
    Cache::put(AdminDashboardService::WHATSAPP_24H_CACHE_KEY, ['y' => 1], 60);
    Cache::put(AdminDashboardService::RECENT_ACTIVITY_CACHE_PREFIX.'5', [['z' => 1]], 30);

    AdminDashboardService::forgetCaches();

    expect(Cache::has(AdminDashboardService::ATTENTION_STATS_CACHE_KEY))->toBeFalse()
        ->and(Cache::has(AdminDashboardService::WHATSAPP_24H_CACHE_KEY))->toBeFalse()
        ->and(Cache::has(AdminDashboardService::RECENT_ACTIVITY_CACHE_PREFIX.'5'))->toBeFalse();
});
