<?php

declare(strict_types=1);

use App\Core\Database\PostgresStatementTimeout;
use Illuminate\Support\Facades\DB;

it('no-ops applyDefaults and raise on non-pgsql connections', function (): void {
    expect(DB::connection()->getDriverName())->not->toBe('pgsql');

    PostgresStatementTimeout::applyDefaults();
    PostgresStatementTimeout::raise();

    expect(true)->toBeTrue();
});

it('exposes a heavy-job timeout literal for export workers', function (): void {
    expect(PostgresStatementTimeout::HEAVY_JOB_TIMEOUT)->toBe('120s');
});
