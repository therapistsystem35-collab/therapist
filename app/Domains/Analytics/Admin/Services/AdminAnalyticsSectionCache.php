<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

final class AdminAnalyticsSectionCache
{
    public const int TTL_SECONDS = 120;

    public function key(string $section, AnalyticsPeriod $filter): string
    {
        return 'admin-analytics:v4:'.$section.':'.$filter->fingerprint();
    }

    public function remember(string $section, AnalyticsPeriod $filter, callable $callback): mixed
    {
        $store = Cache::store();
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
