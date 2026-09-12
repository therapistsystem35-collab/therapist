<?php

declare(strict_types=1);

namespace Tests\Browser;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Browser suite TestCase: clear stray PG backends before migrate:fresh.
 *
 * Pest Browser (and leftover Feature runs) can hold connections on
 * therapist_testing / theralink_test. RefreshDatabase's DROP … CASCADE then
 * deadlocks (40P01). Terminate other client backends first; retry on deadlock.
 */
abstract class PestBrowserTestCase extends TestCase
{
    /**
     * @return void
     */
    protected function beforeRefreshingDatabase()
    {
        $this->terminateOtherTestingDatabaseBackends();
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
                $this->artisan('migrate:fresh', $this->migrateFreshUsing());

                return;
            } catch (QueryException $exception) {
                $attempts++;

                if ($attempts >= 3 || ! str_contains(strtolower($exception->getMessage()), 'deadlock')) {
                    throw $exception;
                }

                usleep(250_000 * $attempts);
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
