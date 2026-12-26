<?php

declare(strict_types=1);

use App\Core\Support\CircuitBreaker;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

function circuitBreaker(int $maxInflight = 3, string $countedFailure = Throwable::class): CircuitBreaker
{
    return new CircuitBreaker(
        name: 'test',
        failureThreshold: 3,
        openSeconds: 60,
        maxInflight: $maxInflight,
        refusal: static fn (bool $open): RuntimeException => new RuntimeException($open ? 'open' : 'busy'),
        countedFailure: $countedFailure,
    );
}

function circuitFail(CircuitBreaker $breaker, Throwable $error): void
{
    try {
        $breaker->run(static fn (): never => throw $error);
    } catch (Throwable) {
    }
}

it('opens after the threshold of failures in a row and refuses calls without running them', function (): void {
    $breaker = circuitBreaker();

    foreach (range(1, 3) as $_) {
        circuitFail($breaker, new LogicException('down'));
    }

    $ran = false;

    expect(fn () => $breaker->run(function () use (&$ran): bool {
        return $ran = true;
    }))->toThrow(RuntimeException::class, 'open')
        ->and($ran)->toBeFalse()
        ->and($breaker->isOpen())->toBeTrue();
});

it('starts counting again after a success', function (): void {
    $breaker = circuitBreaker();

    circuitFail($breaker, new LogicException('down'));
    circuitFail($breaker, new LogicException('down'));

    expect($breaker->run(static fn (): string => 'ok'))->toBe('ok');

    circuitFail($breaker, new LogicException('down'));
    circuitFail($breaker, new LogicException('down'));

    expect($breaker->isOpen())->toBeFalse();
});

it('lets failures it does not count pass through without opening', function (): void {
    $breaker = circuitBreaker(countedFailure: UnexpectedValueException::class);

    foreach (range(1, 5) as $_) {
        circuitFail($breaker, new InvalidArgumentException('caller bug'));
    }

    expect($breaker->isOpen())->toBeFalse();

    foreach (range(1, 3) as $_) {
        circuitFail($breaker, new UnexpectedValueException('down'));
    }

    expect($breaker->isOpen())->toBeTrue();
});

it('refuses a call over the in-flight cap and frees the slot when a call ends', function (): void {
    $breaker = circuitBreaker(maxInflight: 1);

    $inner = null;
    $breaker->run(function () use ($breaker, &$inner): void {
        try {
            $breaker->run(static fn (): null => null);
        } catch (RuntimeException $refused) {
            $inner = $refused->getMessage();
        }
    });

    expect($inner)->toBe('busy')
        ->and($breaker->run(static fn (): string => 'free'))->toBe('free');
});
