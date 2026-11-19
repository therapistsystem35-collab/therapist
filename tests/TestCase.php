<?php

namespace Tests;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Safety guard — abort if tests are about to run against the dev database.
        // Allowed: therapist_testing and therapist_testing_<name> (per-agent databases and
        // ParaTest clones such as therapist_testing_iso_test_2). Never plain `therapist`.
        // Skipped on CI where phpunit.xml + the workflow Postgres service are authoritative.
        if (! getenv('GITHUB_ACTIONS')) {
            $currentDb = (string) config('database.connections.pgsql.database');
            if (! $this->isAllowedLocalTestingDatabase($currentDb)) {
                throw new RuntimeException(
                    "DANGER: Tests are running against the '{$currentDb}' database, not a testing database. ".
                    'Run tests with: docker compose exec app php artisan test'
                );
            }
        }

        // Flush cache between tests so per-therapist counts, search indexes, and
        // RateLimiter buckets never leak across RefreshDatabase cycles. With
        // CACHE_STORE=array (see .env.testing) this is process-local; flush remains
        // cheap insurance if a test overrides the store to redis.
        \Illuminate\Support\Facades\Cache::flush();

        // CI/local Pest have no Redis — keep dedicated redis queue connections sync.
        if ($this->app->environment('testing')) {
            config([
                'queue.connections.exports.driver' => 'sync',
                'queue.connections.redis.driver' => 'sync',
                'cache.default' => 'array',
            ]);
        }

        // Safety net: no test may reach a real remote disk (r2 is the PRODUCTION bucket).
        // Every s3-driver disk is replaced by a local fake; tests may fake again themselves.
        foreach (config('filesystems.disks', []) as $name => $diskConfig) {
            if (($diskConfig['driver'] ?? null) === 's3') {
                \Illuminate\Support\Facades\Storage::fake($name);
            }
        }

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            VerifyCsrfToken::class,
        ]);

        // Prevent real Twilio SDK calls in tests.
        // Tests that assert activation message behaviour mock NotificationDispatcher directly,
        // which overrides this binding. All other tests get a no-op channel
        // so patient creation does not try to initialise the Twilio client.
        $this->app->bind(
            \App\Domains\Automation\Interface\Channels\IMessageChannel::class,
            fn () => new class implements \App\Domains\Automation\Interface\Channels\IMessageChannel
            {
                public function send(\App\Domains\Automation\DTO\MessageData $data): void {}
            }
        );

        if ($this->app->environment('testing')) {
            $this->app->bind(
                \App\Core\Security\Interface\Services\ITurnstileService::class,
                fn () => new class implements \App\Core\Security\Interface\Services\ITurnstileService
                {
                    public function verify(string $token, ?string $remoteIp = null): \App\Core\Security\DTO\TurnstileVerificationResult
                    {
                        return new \App\Core\Security\DTO\TurnstileVerificationResult(
                            success: trim($token) !== '',
                        );
                    }
                },
            );
        }
    }

    /**
     * Local Docker safety: only testing DBs (and Laravel ParallelTesting clones).
     */
    protected function isAllowedLocalTestingDatabase(string $database): bool
    {
        return preg_match('/^therapist_testing(_[a-z0-9]+)*$/', $database) === 1;
    }
}
