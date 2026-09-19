<?php

declare(strict_types=1);

namespace App\Core\Bootstrap;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

/**
 * Fail closed when a deployed environment would silently push
 * cache / session / queue onto the primary database.
 *
 * Local + testing stay flexible (array/sync/database OK).
 * Production and staging require Redis for all three drivers and
 * distinct Redis logical DBs for queue vs cache.
 */
final class AssertProductionInfraConfiguration
{
    /** @var list<string> */
    private const ENFORCED_ENVIRONMENTS = ['production', 'staging'];

    public function __invoke(Application $app): void
    {
        if (! $app->environment(self::ENFORCED_ENVIRONMENTS)) {
            return;
        }

        // Bare `composer install` / `package:discover` often has no .env, so Laravel
        // defaults APP_ENV to "production". Only enforce when the environment is
        // explicitly set (Docker compose / .env always set APP_ENV on deploy).
        if (! $this->appEnvIsExplicitlyEnforced()) {
            return;
        }

        $this->assertRedisDrivers();
        $this->assertDistinctRedisDatabases();
        $this->assertSessionEncryption();
    }

    private function appEnvIsExplicitlyEnforced(): bool
    {
        $raw = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? getenv('APP_ENV');

        if (! is_string($raw) || $raw === '') {
            return false;
        }

        return in_array($raw, self::ENFORCED_ENVIRONMENTS, true);
    }

    private function assertRedisDrivers(): void
    {
        $drivers = [
            'CACHE_STORE' => (string) config('cache.default'),
            'SESSION_DRIVER' => (string) config('session.driver'),
            'QUEUE_CONNECTION' => (string) config('queue.default'),
        ];

        $bad = [];

        foreach ($drivers as $envKey => $value) {
            if ($value !== 'redis') {
                $bad[] = "{$envKey}={$value}";
            }
        }

        if ($bad === []) {
            return;
        }

        throw new RuntimeException(
            'Production/staging infra misconfigured: cache, session, and queue must use Redis. '
            .'Got: '.implode(', ', $bad).'. '
            .'Set CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis.',
        );
    }

    private function assertDistinctRedisDatabases(): void
    {
        $queueDb = (string) config('database.redis.default.database', '0');
        $cacheDb = (string) config('database.redis.cache.database', '0');

        if ($queueDb !== $cacheDb) {
            return;
        }

        throw new RuntimeException(
            'Production/staging infra misconfigured: REDIS_DB and REDIS_CACHE_DB must differ '
            ."(both are currently '{$queueDb}'). Use REDIS_DB=0 and REDIS_CACHE_DB=1.",
        );
    }

    private function assertSessionEncryption(): void
    {
        if (config('session.encrypt') === true) {
            return;
        }

        throw new RuntimeException(
            'Production/staging infra misconfigured: SESSION_ENCRYPT must be true. '
            .'Set SESSION_ENCRYPT=true so cookie session payloads are encrypted at rest in Redis.',
        );
    }
}
