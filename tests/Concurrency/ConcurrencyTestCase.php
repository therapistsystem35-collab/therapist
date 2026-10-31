<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Base case for tests that need real commits across several database sessions
 * (spec 22.3). RefreshDatabase wraps each test in one transaction on one
 * connection, so a second process would never see the test's rows and the lock
 * would never be contested. Here the database is still migrated by
 * RefreshDatabase (which also lets ParaTest create its per process database),
 * but nothing is wrapped: rows are committed for real.
 *
 * Isolation instead comes from cleanDatabase(): it records which tables hold
 * rows before the test and truncates every table the test dirtied afterwards,
 * so the other tests that share the database see the migrated state they expect.
 * If a table that held rows beforehand (migration seed data) changed, it rebuilds
 * the database with migrate:fresh rather than leave it different.
 *
 * Only ever runs against a booking test database. TestCase already refuses
 * anything that is not a testing database, and this class narrows it again.
 */
abstract class ConcurrencyTestCase extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, int> */
    private array $baseline = [];

    protected function beginDatabaseTransaction(): void
    {
        // Deliberately empty: this suite commits.
    }

    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) config('database.connections.pgsql.database');

        if (preg_match('/^therapist_testing_booking(_test_\d+)?$/', $database) !== 1) {
            throw new RuntimeException("Concurrency tests only run against therapist_testing_booking, not '{$database}'.");
        }

        $this->baseline = $this->tableCounts();
    }

    protected function tearDown(): void
    {
        if ($this->baseline !== []) {
            $this->cleanDatabase();
        }

        parent::tearDown();
    }

    /**
     * @return array<string, int>
     */
    private function tableCounts(): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT table_name AS name,
                   (xpath('/row/c/text()', query_to_xml(format('select count(*) as c from %I.%I', table_schema, table_name), false, true, '')))[1]::text::int AS total
            FROM information_schema.tables
            WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
            SQL);

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row->name] = (int) $row->total;
        }

        return $counts;
    }

    protected function cleanDatabase(): void
    {
        $now = $this->tableCounts();

        $dirty = [];
        foreach ($now as $table => $total) {
            if ($table !== 'migrations' && $total > 0 && ($this->baseline[$table] ?? 0) === 0) {
                $dirty[] = '"'.$table.'"';
            }
        }

        if ($dirty !== []) {
            DB::statement('TRUNCATE TABLE '.implode(', ', $dirty).' RESTART IDENTITY CASCADE');
        }

        if ($this->tableCounts() !== $this->baseline) {
            // A table that held seed rows changed. Rebuild rather than leave it different.
            Artisan::call('migrate:fresh', ['--force' => true]);
            RefreshDatabaseState::$migrated = true;
        }
    }
}
