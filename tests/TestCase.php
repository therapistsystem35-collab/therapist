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
        // Tests must ONLY run against therapist_testing, never therapist.
        // Skipped on CI where phpunit.xml + the workflow Postgres service are authoritative.
        if (! getenv('GITHUB_ACTIONS')) {
            $currentDb = config('database.connections.pgsql.database');
            if ($currentDb !== 'therapist_testing') {
                throw new RuntimeException(
                    "DANGER: Tests are running against the '{$currentDb}' database, not 'therapist_testing'. ".
                    'Run tests with: docker compose exec app php artisan test'
                );
            }
        }

        // The test environment now uses Redis for cache (see .env.testing),
        // and Redis state survives between tests — unlike the array store
        // it replaces. Without an explicit flush per test, cached entries
        // written by an earlier test (per-therapist active patient count,
        // the system:patients_user_list backing the Add Patient search
        // modal, RateLimiter buckets, etc.) leak into the next test and
        // silently corrupt assertions that depend on a fresh DB snapshot
        // (RefreshDatabase resets the DB but never touched the cache).
        //
        // Cache::flush() targets only the configured cache store
        // (REDIS_CACHE_DB = 1 in config/database.php), so queue jobs and
        // any other Redis-backed state living on a different DB index
        // are unaffected.
        \Illuminate\Support\Facades\Cache::flush();

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            VerifyCsrfToken::class,
        ]);

        // Prevent real Twilio SDK calls in tests.
        // Tests that assert activation message behaviour mock INotificationDispatcher directly,
        // which overrides this binding. All other tests get a no-op channel
        // so patient creation does not try to initialise the Twilio client.
        $this->app->bind(
            \App\Domains\Automation\Interface\Channels\IMessageChannel::class,
            fn () => new class implements \App\Domains\Automation\Interface\Channels\IMessageChannel {
                public function send(\App\Domains\Automation\DTO\MessageData $data): void {}
            }
        );

        if ($this->app->environment('testing')) {
            $this->app->bind(
                \App\Core\Security\Interface\Services\ITurnstileService::class,
                fn () => new class implements \App\Core\Security\Interface\Services\ITurnstileService {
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
}
