<?php

declare(strict_types=1);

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
    ]);
}

it('passes when database is fine and redis is not in use', function (): void {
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

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth());

    expect(true)->toBeTrue();
});

it('passes redis check when redis is in use and connection is fine', function (): void {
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

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth());

    expect(true)->toBeTrue();
});

it('passes redis check when only one driver uses redis', function (): void {
    config([
        'cache.default' => 'database',
        'session.driver' => 'database',
        'queue.default' => 'redis',
    ]);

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

    app(CheckDependencyHealth::class)->handle(new DiagnosingHealth());

    expect(true)->toBeTrue();
});

it('throws a generic message when database check fails', function (): void {
    DB::shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andThrow(new RuntimeException('SQLSTATE connection to secret-db.internal failed'));

    expect(fn () => app(CheckDependencyHealth::class)->handle(new DiagnosingHealth()))
        ->toThrow(RuntimeException::class, 'Database unreachable');
});

it('throws a generic message when redis check fails and redis is in use', function (): void {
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

    expect(fn () => app(CheckDependencyHealth::class)->handle(new DiagnosingHealth()))
        ->toThrow(RuntimeException::class, 'Redis unreachable');
});
