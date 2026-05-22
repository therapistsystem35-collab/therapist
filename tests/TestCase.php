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
        $currentDb = config('database.connections.pgsql.database');
        if ($currentDb !== 'therapist_testing') {
            throw new RuntimeException(
                "DANGER: Tests are running against the '{$currentDb}' database, not 'therapist_testing'. ".
                'Run tests with: docker compose exec app php artisan test'
            );
        }

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            VerifyCsrfToken::class,
        ]);
    }
}
