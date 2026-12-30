<?php

declare(strict_types=1);

it('gives every object storage disk a connect timeout and a stall cut-off', function (string $disk): void {
    $http = config("filesystems.disks.{$disk}.http");

    expect($http['connect_timeout'])->toBe(5.0)
        ->and($http['curl'][CURLOPT_LOW_SPEED_LIMIT])->toBe(1)
        ->and($http['curl'][CURLOPT_LOW_SPEED_TIME])->toBe(60)
        // No total limit: a large export or upload may take as long as it keeps moving.
        ->and($http)->not->toHaveKey('timeout');
})->with(['s3', 'r2', 'r2_avatars']);

it('keeps a hung Reverb from holding a request for long', function (): void {
    expect(config('broadcasting.connections.reverb.client_options'))
        ->toBe(['connect_timeout' => 2.0, 'timeout' => 3.0]);
});
