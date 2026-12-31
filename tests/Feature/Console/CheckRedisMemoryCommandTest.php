<?php

declare(strict_types=1);

use App\Console\Commands\CheckRedisMemoryCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * @param  array<string, mixed>  $info
 */
function fakeRedisMemoryInfo(array $info): void
{
    $connection = Mockery::mock();
    $connection->shouldReceive('info')->with('memory')->andReturn($info);
    Redis::shouldReceive('connection')->andReturn($connection);
}

beforeEach(function (): void {
    Cache::forget(CheckRedisMemoryCommand::ALERT_KEY);
    Log::spy();
});

it('stays quiet below 80% of maxmemory', function (): void {
    fakeRedisMemoryInfo(['used_memory' => 799, 'maxmemory' => 1000]);

    $this->artisan('theralink:check-redis-memory')->assertSuccessful();

    Log::shouldNotHaveReceived('warning', fn (string $message): bool => $message === 'redis.memory_high');
});

it('warns once an hour at 80% of maxmemory or more (phpredis flat INFO)', function (): void {
    fakeRedisMemoryInfo(['used_memory' => 850, 'maxmemory' => 1000, 'maxmemory_policy' => 'volatile-lru']);

    $this->artisan('theralink:check-redis-memory')->assertSuccessful();
    $this->artisan('theralink:check-redis-memory')->assertSuccessful();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context = []): bool => $message === 'redis.memory_high'
            && $context['percent'] === 85
            && $context['policy'] === 'volatile-lru')
        ->once();
});

it('reads the predis INFO shape, nested under the section name', function (): void {
    fakeRedisMemoryInfo(['Memory' => ['used_memory' => 900, 'maxmemory' => 1000]]);

    $this->artisan('theralink:check-redis-memory')->assertSuccessful();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context = []): bool => $message === 'redis.memory_high' && $context['percent'] === 90)
        ->once();
});

it('skips a Redis with no maxmemory cap', function (): void {
    fakeRedisMemoryInfo(['used_memory' => 5000, 'maxmemory' => 0]);

    $this->artisan('theralink:check-redis-memory')->assertSuccessful();

    Log::shouldNotHaveReceived('warning', fn (string $message): bool => $message === 'redis.memory_high');
});

it('is scheduled every fifteen minutes', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'theralink:check-redis-memory'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *');
});
