<?php

declare(strict_types=1);

it('uses only the single channel in the default stack', function (): void {
    expect(config('logging.channels.stack.channels'))->toBe(['single'])
        ->and(config('logging.channels'))->toHaveKeys(['single', 'daily'])
        ->and(config('logging.channels'))->not->toHaveKey('logbull')
        ->and(config('logging.channels.stack.channels'))->not->toContain('openai')
        ->and(config('logging.channels.openai.path'))->toBe(storage_path('logs/openai.log'));
});

it('still records health check failures to the default log stack during tests', function (): void {
    config([
        'app.debug' => false,
        'cache.default' => 'redis',
        'session.driver' => 'redis',
        'queue.default' => 'redis',
    ]);

    Illuminate\Support\Facades\Redis::shouldReceive('connection')
        ->andReturn($redisConnection = Mockery::mock());

    $redisConnection->shouldReceive('ping')
        ->andThrow(new RuntimeException('Connection refused tcp://secret-redis:6379'));

    $stackWrites = 0;

    Illuminate\Support\Facades\Log::listen(static function ($event) use (&$stackWrites): void {
        if ($event->message === 'Health check failed: redis unreachable') {
            $stackWrites++;
        }
    });

    $this->get('/up')->assertStatus(500);

    expect($stackWrites)->toBe(1);
});
