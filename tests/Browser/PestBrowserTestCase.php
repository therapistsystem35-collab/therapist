<?php

declare(strict_types=1);

namespace Tests\Browser;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Throwable;

/**
 * Browser suite TestCase.
 *
 * Pest Browser serves HTTP in-process (often a second PDO). Feature-style
 * per-test transactions leave idle-in-transaction locks that deadlock the next
 * migrate:fresh, so Browser tests keep committed data visible to Playwright.
 *
 * Performance: migrate:fresh once per process, then truncate tables between
 * tests (same isolation, far cheaper than 161 migrations × ~90 tests).
 *
 * Local Docker often has concurrent Feature pest on therapist_testing. We
 * terminate other backends before migrate:fresh, set a lock_timeout, and retry
 * so we fail/retry instead of hanging forever on DROP.
 *
 * Important: do NOT also `->use(RefreshDatabase::class)` in Pest.php for Browser.
 * A trait on the generated Pest child class would override these methods and
 * re-introduce beginDatabaseTransaction() (Playwright then cannot see seed data).
 */
abstract class PestBrowserTestCase extends TestCase
{
    use DatabaseTruncation;
    use RefreshDatabase {
        refreshDatabase as private unusedRefreshDatabaseWithTransactions;
    }

    /**
     * Define hooks to migrate / truncate the database before each test.
     *
     * @return void
     */
    public function refreshDatabase()
    {
        $attempts = 0;

        while (true) {
            try {
                $this->beforeRefreshingDatabase();
                $this->refreshBrowserDatabase();
                $this->afterRefreshingDatabase();

                return;
            } catch (Throwable $exception) {
                $attempts++;

                if ($attempts >= 8 || ! $this->isRetryableBrowserDatabaseException($exception)) {
                    throw $exception;
                }

                // Schema may be half-applied — force a fresh migrate on retry.
                RefreshDatabaseState::$migrated = false;
                $this->recoverTestingDatabaseConnection();
                usleep(300_000 * $attempts);
            }
        }
    }

    /**
     * Migrate once per process, then truncate for subsequent tests.
     *
     * @return void
     */
    protected function refreshBrowserDatabase(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->clearOtherTestingDatabaseBackends();
            $this->migrateDatabases();

            $this->app[Kernel::class]->setArtisan(null);

            RefreshDatabaseState::$migrated = true;

            $this->reconnectTestingDatabase();

            if (! Schema::connection((string) config('database.default'))->hasTable('users')) {
                throw new \RuntimeException('Database reconnect after migrate:fresh failed to find users table.');
            }

            $this->clearBrowserSessionFiles();

            return;
        }

        $this->truncateTablesForAllConnections();
        $this->reconnectTestingDatabase();
        $this->clearBrowserSessionFiles();
    }

    /**
     * File-session leftovers can outlive truncated users and confuse the next test.
     */
    private function clearBrowserSessionFiles(): void
    {
        $path = storage_path('framework/sessions');

        if (! is_dir($path)) {
            return;
        }

        foreach (File::files($path) as $file) {
            File::delete($file->getPathname());
        }
    }

    /**
     * @return void
     */
    protected function migrateDatabases()
    {
        $attempts = 0;

        while (true) {
            try {
                $this->clearOtherTestingDatabaseBackends();

                // Artisan migrate:fresh uses a fresh PDO — SET lock_timeout on
                // the test connection does not apply. PGOPTIONS is inherited.
                putenv('PGOPTIONS=-c lock_timeout=3s');
                $_ENV['PGOPTIONS'] = '-c lock_timeout=3s';
                $_SERVER['PGOPTIONS'] = '-c lock_timeout=3s';

                $this->artisan('migrate:fresh', $this->migrateFreshUsing());

                $this->reconnectTestingDatabase();

                if (! Schema::connection((string) config('database.default'))->hasTable('users')) {
                    throw new QueryException(
                        (string) config('database.default'),
                        'migrate:fresh left users missing',
                        [],
                        new \RuntimeException('migrate:fresh left users missing'),
                    );
                }

                return;
            } catch (Throwable $exception) {
                $attempts++;

                if ($attempts >= 8 || ! $this->isRetryableBrowserDatabaseException($exception)) {
                    throw $exception;
                }

                $this->recoverTestingDatabaseConnection();
                usleep(300_000 * $attempts);
            }
        }
    }

    private function reconnectTestingDatabase(): void
    {
        $connection = (string) config('database.default');

        DB::purge($connection);
        DB::reconnect($connection);
    }

    private function isRetryableBrowserDatabaseException(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'deadlock')
            || str_contains($message, 'lock_timeout')
            || str_contains($message, 'canceling statement due to lock timeout')
            || str_contains($message, 'users missing')
            || str_contains($message, 'already exists')
            || str_contains($message, 'does not exist')
            || str_contains($message, 'drop table')
            || str_contains($message, 'pg_type_typname_nsp_index')
            || str_contains($message, 'no connection to the server')
            || str_contains($message, 'server closed the connection')
            || str_contains($message, 'terminating connection')
            || str_contains($message, 'already an active transaction')
            || str_contains($message, 'failed to find users table');
    }

    private function recoverTestingDatabaseConnection(): void
    {
        $connection = (string) config('database.default');

        try {
            DB::purge($connection);
        } catch (Throwable) {
            // Best-effort.
        }

        try {
            DB::reconnect($connection);
        } catch (Throwable) {
            // Postgres may still be recovering; next retry will try again.
        }
    }

    private function clearOtherTestingDatabaseBackends(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! in_array($database, ['therapist_testing', 'therapist_testing_iso', 'theralink_test'], true)
            && preg_match('/^therapist_testing(_iso)?_test_\d+$/', $database) !== 1
            && preg_match('/^theralink_test_test_\d+$/', $database) !== 1) {
            return;
        }

        $this->recoverTestingDatabaseConnection();

        for ($i = 0; $i < 8; $i++) {
            try {
                DB::connection($connection)->statement(<<<'SQL'
                    SELECT pg_terminate_backend(pid)
                    FROM pg_stat_activity
                    WHERE datname = current_database()
                      AND pid <> pg_backend_pid()
                      AND backend_type = 'client backend'
                    SQL);
            } catch (Throwable) {
                $this->recoverTestingDatabaseConnection();
            }

            try {
                DB::purge($connection);
                DB::reconnect($connection);

                $others = (int) (DB::connection($connection)->selectOne(<<<'SQL'
                    SELECT count(*)::int AS c
                    FROM pg_stat_activity
                    WHERE datname = current_database()
                      AND pid <> pg_backend_pid()
                      AND backend_type = 'client backend'
                    SQL)->c ?? 0);
            } catch (Throwable) {
                $this->recoverTestingDatabaseConnection();
                usleep(50_000);

                continue;
            }

            if ($others === 0) {
                return;
            }

            usleep(50_000);
        }
    }
}
