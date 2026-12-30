<?php

declare(strict_types=1);

use App\Core\Support\HttpTimeout;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Http\Client\ConnectionException;

function guzzleFailure(array $context): ConnectionException
{
    $guzzle = new ConnectException('cURL error', new Request('POST', 'http://renderer.test/pdf'), null, $context);

    return new ConnectionException($guzzle->getMessage(), 0, $guzzle);
}

it('is true for a timeout after the connection was made', function (): void {
    expect(HttpTimeout::afterConnect(guzzleFailure(['errno' => 28, 'connect_time' => 0.004])))->toBeTrue();
});

it('is false for a connect timeout', function (): void {
    expect(HttpTimeout::afterConnect(guzzleFailure(['errno' => 28, 'connect_time' => 0.0])))->toBeFalse();
});

it('is false for a refused connection or an unknown host', function (): void {
    expect(HttpTimeout::afterConnect(guzzleFailure(['errno' => 7, 'connect_time' => 0.0])))->toBeFalse()
        ->and(HttpTimeout::afterConnect(guzzleFailure(['errno' => 6])))->toBeFalse();
});

it('is false without cURL details', function (): void {
    expect(HttpTimeout::afterConnect(new ConnectionException('down')))->toBeFalse()
        ->and(HttpTimeout::afterConnect(guzzleFailure([])))->toBeFalse();
});
