<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Operational logging for Filament filter-apply query batches.
 * Emits to LogBull only when queries exceed SLOW_QUERY_MS or the apply fails.
 */
final class FilterApplyDebugLogger
{
    public function slowQueryThresholdMs(): int
    {
        return (int) env('SLOW_QUERY_MS', 1000);
    }

    /**
     * @param  array{
     *     screen: string,
     *     conditions: array<string, mixed>,
     *     queries: list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>,
     *     returned: array<string, mixed>
     * }  $payload
     */
    public function logIfSlow(array $payload): bool
    {
        if (! $this->hasSlowQuery($payload['queries'])) {
            return false;
        }

        Log::channel('logbull')->warning('Slow query detected', [
            'source' => 'filter_apply',
            ...$payload,
        ]);

        return true;
    }

    /**
     * @param  array{
     *     screen: string,
     *     conditions: array<string, mixed>,
     *     queries: list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>,
     *     returned: array<string, mixed>
     * }  $payload
     */
    public function logError(array $payload, Throwable $exception): void
    {
        $message = $exception->getMessage();
        if ($message === '') {
            $message = $exception::class;
        }

        Log::channel('logbull')->error('filter.apply.failed', [
            'source' => 'filter_apply',
            ...$payload,
            'exception_class' => $exception::class,
            'message' => LogRedactor::maskSensitiveSubstrings($message),
        ]);
    }

    /**
     * @param  list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>  $queries
     */
    private function hasSlowQuery(array $queries): bool
    {
        $threshold = $this->slowQueryThresholdMs();

        foreach ($queries as $query) {
            $timeMs = $query['time_ms'] ?? 0;
            if ($timeMs !== null && (float) $timeMs >= $threshold) {
                return true;
            }
        }

        return false;
    }
}
