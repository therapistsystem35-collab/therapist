<?php

declare(strict_types=1);

use App\Core\Bootstrap\AssertProductionInfraConfiguration;
use App\Core\Health\Listeners\CheckDependencyHealth;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

function enableRedisHealthCheckConfig(): void
{
    config([
        'cache.default' => 'redis',
        'session.driver' => 'redis',
        'queue.default' => 'redis',
        'database.redis.default.database' => '0',
        'database.redis.cache.database' => '1',
    ]);
}

it('passes when database is fine and redis is not in use outside production', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    config([
        'cache.default' => 'array',
        'session.driver' => 'array',
        'queue.default' => 'sync',
    ]);

    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['?column?' => 1]]);

    Redis::shouldReceive('connection')->never();

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth);

    expect(true)->toBeTrue();
});

it('passes redis check when redis is in use and connection is fine', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    enableRedisHealthCheckConfig();

    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['?column?' => 1]]);

    Redis::shouldReceive('connection')
        ->once()
        ->andReturn($redisConnection = Mockery::mock());

    $redisConnection->shouldReceive('ping')
        ->once()
        ->andReturn('PONG');

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth);

    expect(true)->toBeTrue();
});

it('requires redis ping in production even when drivers look redis-ready', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    enableRedisHealthCheckConfig();

    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['?column?' => 1]]);

    Redis::shouldReceive('connection')
        ->once()
        ->andReturn($redisConnection = Mockery::mock());

    $redisConnection->shouldReceive('ping')
        ->once()
        ->andReturn(true);

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth);

    expect(true)->toBeTrue();
});

it('throws a generic message when database check fails', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andThrow(new RuntimeException('SQLSTATE connection to secret-db.internal failed'));

    expect(fn () => app(CheckDependencyHealth::class)->handle(new DiagnosingHealth))
        ->toThrow(RuntimeException::class, 'Database unreachable');
});

it('throws a generic message when redis check fails and redis is in use', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    enableRedisHealthCheckConfig();

    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['?column?' => 1]]);

    Redis::shouldReceive('connection')
        ->once()
        ->andReturn($redisConnection = Mockery::mock());

    $redisConnection->shouldReceive('ping')
        ->once()
        ->andThrow(new RuntimeException('Connection refused tcp://secret-redis:6379'));

    expect(fn () => app(CheckDependencyHealth::class)->handle(new DiagnosingHealth))
        ->toThrow(RuntimeException::class, 'Redis unreachable');
});

it('fails health check in production when cache still uses database', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    config([
        'cache.default' => 'database',
        'session.driver' => 'redis',
        'queue.default' => 'redis',
        'database.redis.default.database' => '0',
        'database.redis.cache.database' => '1',
    ]);

    expect(fn () => app(CheckDependencyHealth::class)->handle(new DiagnosingHealth))
        ->toThrow(RuntimeException::class, 'Production/staging infra misconfigured');
});

it('AssertProductionInfraConfiguration rejects shared redis logical DBs', function (): void {
    app()->detectEnvironment(fn (): string => 'staging');

    config([
        'cache.default' => 'redis',
        'session.driver' => 'redis',
        'queue.default' => 'redis',
        'database.redis.default.database' => '0',
        'database.redis.cache.database' => '0',
    ]);

    expect(fn () => app(AssertProductionInfraConfiguration::class)(app()))
        ->toThrow(RuntimeException::class, 'REDIS_DB and REDIS_CACHE_DB must differ');
});

it('AssertProductionInfraConfiguration is a no-op outside production and staging', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    config([
        'cache.default' => 'database',
        'session.driver' => 'database',
        'queue.default' => 'database',
        'database.redis.default.database' => '0',
        'database.redis.cache.database' => '0',
    ]);

    app(AssertProductionInfraConfiguration::class)(app());

    expect(true)->toBeTrue();
});
