<?php

declare(strict_types=1);

namespace App\Core\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Applies PostgreSQL statement / idle-in-transaction timeouts on a connection.
 * Default values come from config/database.php pgsql keys; export jobs may raise.
 */
final class PostgresStatementTimeout
{
    /** Comfortable ceiling for ZIP / PDF export worker queries. */
    public const string HEAVY_JOB_TIMEOUT = '120s';

    public static function applyDefaults(?Connection $connection = null): void
    {
        $connection ??= DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $name = $connection->getName();
        $statementTimeout = (string) config("database.connections.{$name}.statement_timeout", '');
        $idleTimeout = (string) config("database.connections.{$name}.idle_in_transaction_session_timeout", '');

        self::set($connection, $statementTimeout, $idleTimeout);
    }

    public static function raise(string $statementTimeout = self::HEAVY_JOB_TIMEOUT, ?Connection $connection = null): void
    {
        $connection ??= DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $name = $connection->getName();
        $idleTimeout = (string) config("database.connections.{$name}.idle_in_transaction_session_timeout", '');

        self::set($connection, $statementTimeout, $idleTimeout);
    }

    private static function set(Connection $connection, string $statementTimeout, string $idleTimeout): void
    {
        try {
            $pdo = $connection->getPdo();
        } catch (Throwable) {
            return;
        }

        if ($statementTimeout !== '' && self::isSafeTimeout($statementTimeout)) {
            $pdo->exec('SET statement_timeout TO '.$pdo->quote($statementTimeout));
        }

        if ($idleTimeout !== '' && self::isSafeTimeout($idleTimeout)) {
            $pdo->exec('SET idle_in_transaction_session_timeout TO '.$pdo->quote($idleTimeout));
        }
    }

    /** Accepts Postgres interval literals like 30s, 120s, 5min, or bare milliseconds. */
    private static function isSafeTimeout(string $value): bool
    {
        return (bool) preg_match('/^\d+(\s*(ms|s|min|h))?$/i', trim($value));
    }
}
