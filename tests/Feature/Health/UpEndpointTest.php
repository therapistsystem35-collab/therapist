<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

it('returns 200 when dependencies are healthy', function (): void {
    $this->get('/up')
        ->assertOk()
        ->assertSee('Application up');
});

it('returns 500 when database is unreachable without leaking error details', function (): void {
    config(['app.debug' => false]);

    DB::shouldReceive('select')
        ->with('SELECT 1')
        ->andThrow(new RuntimeException('SQLSTATE connection to secret-db.internal:5432 failed for user postgres'));

    $response = $this->get('/up');

    $response->assertStatus(500)
        ->assertSee('Application experiencing problems')
        ->assertDontSee('secret-db.internal')
        ->assertDontSee('postgres');
});

it('returns 500 when redis is unreachable without leaking error details', function (): void {
    config([
        'app.debug' => false,
        'cache.default' => 'redis',
        'session.driver' => 'redis',
        'queue.default' => 'redis',
    ]);

    Redis::shouldReceive('connection')
        ->andReturn($redisConnection = Mockery::mock());

    $redisConnection->shouldReceive('ping')
        ->andThrow(new RuntimeException('Connection refused tcp://secret-redis:6379'));

    $response = $this->get('/up');

    $response->assertStatus(500)
        ->assertSee('Application experiencing problems')
        ->assertDontSee('secret-redis')
        ->assertDontSee('6379');
});
