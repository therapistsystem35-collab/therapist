<?php

declare(strict_types=1);

namespace App\Core\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fail-fast guard for calls to an outside service: opens after `failureThreshold` counted failures in a
 * row and refuses every call for `openSeconds`, caps the calls in flight at `maxInflight`, and closes
 * again on the next success. The counters live in the cache under `{name}:circuit:*`, so every worker
 * shares them.
 */
final readonly class CircuitBreaker
{
    private const int COUNTER_TTL_SECONDS = 300;

    /**
     * @param  Closure(bool): Throwable  $refusal  the exception for a refused call; true while open, false while full
     * @param  class-string<Throwable>  $countedFailure  only these exceptions count toward opening; others pass through
     */
    public function __construct(
        private string $name,
        private int $failureThreshold,
        private int $openSeconds,
        private int $maxInflight,
        private Closure $refusal,
        private string $countedFailure = Throwable::class,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        if ($this->isOpen()) {
            throw ($this->refusal)(true);
        }

        $inflight = (int) Cache::increment($this->key('inflight'));

        if ($inflight === 1) {
            Cache::put($this->key('inflight'), 1, self::COUNTER_TTL_SECONDS);
        }

        if ($inflight > $this->maxInflight) {
            Cache::decrement($this->key('inflight'));

            throw ($this->refusal)(false);
        }

        try {
            $result = $callback();
            $this->recordSuccess();

            return $result;
        } catch (Throwable $exception) {
            if ($exception instanceof $this->countedFailure) {
                $this->recordFailure();
            }

            throw $exception;
        } finally {
            $remaining = (int) Cache::decrement($this->key('inflight'));

            if ($remaining < 0) {
                Cache::forget($this->key('inflight'));
            }
        }
    }

    public function isOpen(): bool
    {
        return (int) Cache::get($this->key('open_until'), 0) > time();
    }

    private function recordSuccess(): void
    {
        Cache::forget($this->key('failures'));
        Cache::forget($this->key('open_until'));
    }

    private function recordFailure(): void
    {
        $failures = (int) Cache::increment($this->key('failures'));

        if ($failures === 1) {
            Cache::put($this->key('failures'), 1, self::COUNTER_TTL_SECONDS);
        }

        if ($failures >= $this->failureThreshold) {
            Cache::put($this->key('open_until'), time() + $this->openSeconds, $this->openSeconds + 5);
            Cache::forget($this->key('failures'));
        }
    }

    private function key(string $counter): string
    {
        return "{$this->name}:circuit:{$counter}";
    }
}
