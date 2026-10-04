<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

final class AdminAnalyticsSectionCache
{
    public const int TTL_SECONDS = 120;

    public function key(string $section, AdminAnalyticsFilterData $filter): string
    {
        return 'admin-analytics:v2:'.$section.':'.$filter->fingerprint();
    }

    public function remember(string $section, AdminAnalyticsFilterData $filter, callable $callback): mixed
    {
        $store = Cache::store(app()->runningUnitTests() ? config('cache.default') : 'redis');
        $key = $this->key($section, $filter);

        if ($store->has($key)) {
            return $store->get($key);
        }

        try {
            return $store->lock($key.':lock', 15)->block(3, function () use ($store, $key, $callback): mixed {
                if ($store->has($key)) {
                    return $store->get($key);
                }

                $value = $callback();
                $store->put($key, $value, self::TTL_SECONDS + random_int(0, 20));

                return $value;
            });
        } catch (LockTimeoutException) {
            if ($store->has($key)) {
                return $store->get($key);
            }

            return $callback();
        }
    }
}
