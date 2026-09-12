<?php

declare(strict_types=1);

namespace Tests\Browser;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Browser suite TestCase.
 *
 * Pest Browser serves HTTP in-process, often on a separate PDO from the test
 * process. Wrapping each test in a DB transaction (Feature RefreshDatabase
 * style) leaves idle-in-transaction sessions that deadlock the next
 * migrate:fresh. Browser tests therefore migrate:fresh per test with committed
 * factory data, terminating stray backends first and retrying on PG deadlocks.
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
                $this->terminateOtherTestingDatabaseBackends();
                usleep(150_000);
                $this->artisan('migrate:fresh', $this->migrateFreshUsing());

                return;
            } catch (QueryException $exception) {
                $attempts++;

                if ($attempts >= 5 || ! str_contains(strtolower($exception->getMessage()), 'deadlock')) {
                    throw $exception;
                }

                usleep(400_000 * $attempts);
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
