<?php

/**
 * Hard stop before Laravel boots (and before RefreshDatabase can run migrate:fresh).
 *
 * Allowed names end in _test, _testing, _testing_iso (the Browser isolation DB) or _testing_booking
 * (the online booking isolation DB, which tests/Concurrency requires).
 * Anything else, including the dev database `therapist`, aborts the run.
 */
if (! function_exists('assertSafeTestDatabase')) {
    function assertSafeTestDatabase(string $database): void
    {
        if (preg_match('/_(test|testing|testing_iso|testing_booking)$/', $database) !== 1) {
            throw new RuntimeException(
                "DANGER: refusing to run tests against database '{$database}'. ".
                'Test databases must end in _test or _testing. Unset PEST_DB_DATABASE or point it at a testing database.'
            );
        }
    }
}

if (! function_exists('ensureTestingDatabaseExists')) {
    function ensureTestingDatabaseExists(string $host, string $port, string $username, string $password, string $database): void
    {
        $pdo = new PDO(
            "pgsql:host={$host};port={$port};dbname=postgres",
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $exists = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $exists->execute([$database]);

        if ($exists->fetchColumn() === false) {
            $pdo->exec('CREATE DATABASE "'.$database.'"');
        }
    }
}
