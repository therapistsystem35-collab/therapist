<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Stale-while-revalidate cache for Admin Analytics sections, shared by every
 * admin and by the CSV export.
 *
 * Key: admin-analytics:v{version}:{section}[.s{shape}]:{period fingerprint}. The version
 * is bumped by AdminAnalyticsCacheVersionObserver on therapist and billing
 * changes, which orphans every older key at once.
 *
 * Cache::flexible() only locks the background refresh of a stale value. A cold
 * miss (no value at all) runs the callback in every concurrent request, so that
 * path keeps a build lock: one request computes, the others wait and reuse it.
 */
final class AdminAnalyticsSectionCache
{
    public const string PREFIX = 'admin-analytics';

    public const string VERSION_KEY = 'admin-analytics:version';

    /** [fresh, stale] seconds per section. */
    public const array TTLS = [
        'attention' => [60, 300],
        'kpi_primary' => [120, 600],
        'kpi_secondary' => [120, 600],
        'revenue' => [120, 600],
        'sessions' => [300, 1800],
        'usage' => [300, 1800],
        // Not in the brief: activity rankings change about as fast as sessions and messages.
        'top' => [300, 1800],
        'growth' => [600, 3600],
        'engagement' => [600, 3600],
        'therapist_usage' => [900, 7200],
        'sessions_heatmap' => [900, 7200],
        'distributions' => [900, 7200],
    ];

    /**
     * Payload shape revision per section. Bump a section's number when its payload
     * changes shape, so values cached in the old shape (kept up to a week for past
     * periods) are never served to the new page or export.
     */
    public const array SHAPES = [
        // 2: the peak hours chart joined the heatmap in this section.
        'sessions_heatmap' => 2,
    ];

    public const array FILTER_OPTIONS_TTL = [600, 3600];

    /** Any period that ended before today cannot change except through a version bump. */
    public const array PAST_PERIOD_TTL = [86400, 604800];

    /** How long a cold build may run, and how long other requests wait for it. */
    private const int BUILD_LOCK_SECONDS = 30;

    private const int BUILD_WAIT_SECONDS = 10;

    public function key(string $section, AnalyticsPeriod $period): string
    {
        $shape = isset(self::SHAPES[$section]) ? '.s'.self::SHAPES[$section] : '';

        return self::PREFIX.':v'.$this->version().':'.$section.$shape.':'.$period->fingerprint();
    }

    public function optionsKey(): string
    {
        return self::PREFIX.':v'.$this->version().':filter-options';
    }

    /** @return array{0: int, 1: int} */
    public function ttl(string $section, AnalyticsPeriod $period): array
    {
        if ($this->isPast($period)) {
            return self::PAST_PERIOD_TTL;
        }

        return self::TTLS[$section] ?? throw new \InvalidArgumentException("No cache times for analytics section [{$section}].");
    }

    public function remember(string $section, AnalyticsPeriod $period, callable $callback): mixed
    {
        return $this->flexible($this->key($section, $period), $this->ttl($section, $period), $callback);
    }

    public function rememberOptions(callable $callback): mixed
    {
        return $this->flexible($this->optionsKey(), self::FILTER_OPTIONS_TTL, $callback);
    }

    public function version(): int
    {
        $store = $this->store();
        $store->add(self::VERSION_KEY, 1);

        return (int) $store->get(self::VERSION_KEY, 1);
    }

    public function bumpVersion(): void
    {
        $store = $this->store();
        // add() first so the very first bump moves 1 -> 2 instead of creating the key at 1.
        $store->add(self::VERSION_KEY, 1);
        $store->increment(self::VERSION_KEY);
    }

    /** The period ends (exclusive) at or before the start of today in its own zone. */
    public function isPast(AnalyticsPeriod $period): bool
    {
        return $period->to->lessThanOrEqualTo($period->now->setTimezone($period->timezone)->startOfDay());
    }

    /** @param  array{0: int, 1: int}  $ttl */
    private function flexible(string $key, array $ttl, callable $callback): mixed
    {
        $store = $this->store();
        $returned = false;

        // Called synchronously only on a cold miss; a stale refresh runs after the
        // response, by which time $returned is true and flexible's own lock applies.
        $build = function () use ($store, $key, $callback, &$returned): mixed {
            if ($returned) {
                return $callback();
            }

            try {
                return $store->lock($key.':build', self::BUILD_LOCK_SECONDS)->block(self::BUILD_WAIT_SECONDS, function () use ($store, $key, $callback): mixed {
                    return $store->get($key) ?? $callback();
                });
            } catch (LockTimeoutException) {
                return $store->get($key) ?? $callback();
            }
        };

        // A refresh lock with an expiry, so a crashed refresh cannot block refreshes until the stale time runs out.
        $value = $store->flexible($key, $ttl, $build, ['seconds' => self::BUILD_LOCK_SECONDS]);
        $returned = true;

        return $value;
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
