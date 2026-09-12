<?php

declare(strict_types=1);

namespace Tests\Browser;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Browser suite TestCase.
 *
 * Pest Browser serves HTTP in-process (often a second PDO). Feature-style
 * per-test transactions leave idle-in-transaction locks that deadlock the next
 * migrate:fresh, so Browser tests migrate:fresh per test with committed data.
 *
 * Do not terminate other backends on the happy path — that races DROP CASCADE
 * and can leave therapist_testing without tables. Terminate only when retrying
 * a deadlock.
 */
abstract class PestBrowserTestCase extends TestCase
{
    /**
     * @return void
     */
    protected function refreshTestDatabase()
    {
        $this->migrateDatabases();

        $this->app[Kernel::class]->setArtisan(null);

        RefreshDatabaseState::$migrated = true;

        // Do not beginDatabaseTransaction(): Playwright HTTP must see committed rows.
    }

    /**
     * @return void
     */
    protected function migrateDatabases()
    {
        $attempts = 0;

        while (true) {
            try {
                // Always clear leftover Feature/Browser sessions before DROP.
                // Concurrent Feature on therapist_testing otherwise holds
                // idle-in-transaction locks and migrate:fresh hangs forever.
                $this->terminateOtherTestingDatabaseBackends();
                usleep(200_000 + (150_000 * $attempts));

                $this->artisan('migrate:fresh', $this->migrateFreshUsing());

                if (! Schema::hasTable('users')) {
                    throw new QueryException(
                        (string) config('database.default'),
                        'migrate:fresh left users missing',
                        [],
                        new \RuntimeException('migrate:fresh left users missing'),
                    );
                }

                return;
            } catch (QueryException $exception) {
                $attempts++;

                $retryable = str_contains(strtolower($exception->getMessage()), 'deadlock')
                    || str_contains(strtolower($exception->getMessage()), 'users missing');

                if ($attempts >= 5 || ! $retryable) {
                    throw $exception;
                }
            }
        }
    }

    private function terminateOtherTestingDatabaseBackends(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! in_array($database, ['therapist_testing', 'theralink_test'], true)) {
            return;
        }

        try {
            DB::connection($connection)->statement(<<<'SQL'
                SELECT pg_terminate_backend(pid)
                FROM pg_stat_activity
                WHERE datname = current_database()
                  AND pid <> pg_backend_pid()
                  AND backend_type = 'client backend'
                SQL);
        } catch (\Throwable) {
            // Best-effort; migrate:fresh may still succeed.
        }

        DB::purge($connection);
        DB::reconnect($connection);
    }
}
