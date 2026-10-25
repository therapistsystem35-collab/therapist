<?php

declare(strict_types=1);

use App\Core\Database\PostgresStatementTimeout;
use Illuminate\Support\Facades\DB;

it('no-ops applyDefaults and raise on non-pgsql connections', function (): void {
    config([
        'database.connections.sqlite_timeout_probe' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ],
    ]);

    $connection = DB::connection('sqlite_timeout_probe');

    expect($connection->getDriverName())->not->toBe('pgsql');

    PostgresStatementTimeout::applyDefaults($connection);
    PostgresStatementTimeout::raise(connection: $connection);

    expect(true)->toBeTrue();
});

it('exposes a heavy-job timeout literal for export workers', function (): void {
    expect(PostgresStatementTimeout::HEAVY_JOB_TIMEOUT)->toBe('120s');
});
