<?php

declare(strict_types=1);

it('strips logbull from the stack channel in the testing environment', function (): void {
    expect(config('app.env'))->toBe('testing')
        ->and(config('logging.channels.stack.channels'))->not->toContain('logbull');
});

it('does not ship health check errors to the logbull stack channel during tests', function (): void {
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
