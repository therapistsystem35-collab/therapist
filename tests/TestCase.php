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
        // Tests must ONLY run against therapist_testing / therapist_testing_iso, never therapist.
        // Skipped on CI where phpunit.xml + the workflow Postgres service are authoritative.
        if (! getenv('GITHUB_ACTIONS')) {
            $currentDb = config('database.connections.pgsql.database');
            $allowed = ['therapist_testing', 'therapist_testing_iso'];
            if (! in_array($currentDb, $allowed, true)) {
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
}
