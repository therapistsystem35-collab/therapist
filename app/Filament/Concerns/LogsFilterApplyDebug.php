<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Core\Logging\FilterApplyDebugLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Throwable;

/**
 * Debug helper for Apply-filters: captures query batches for operational
 * logging (slow/error only via FilterApplyDebugLogger) and optional
 * browser DevTools output when APP_DEBUG is true.
 *
 * Query capture is enabled when either:
 * - `config('app.debug')` is true (local/dev), or
 * - `config('app.filter_debug_logging')` is true (`FILTER_DEBUG_LOGGING`)
 *   so Fly/production capture can run without full APP_DEBUG.
 */
trait LogsFilterApplyDebug
{
    private bool $filterApplyDebugPending = false;

    protected function beginFilterApplyDebug(): void
    {
        if (! $this->isFilterApplyDebugEnabled()) {
            return;
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->filterApplyDebugPending = true;
    }

    /**
     * @param  array<string, mixed>  $conditions
     * @param  array<string, mixed>  $returned
     */
    protected function flushFilterApplyDebug(string $screen, array $conditions, array $returned): void
    {
        $this->finalizeFilterApplyDebug($screen, $conditions, $returned, null);
    }

    /**
     * Runs filter refresh logic and always finalizes debug capture in finally.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @param  callable(T|null): array<string, mixed>  $buildConditions
     * @param  callable(T): array<string, mixed>  $buildReturned
     * @return T
     */
    protected function withFilterApplyDebugCompletion(
        string $screen,
        callable $action,
        callable $buildConditions,
        callable $buildReturned,
    ): mixed {
        if (! $this->filterApplyDebugPending || ! $this->isFilterApplyDebugEnabled()) {
            return $action();
        }

        $exception = null;
        $result = null;

        try {
            $result = $action();

            return $result;
        } catch (Throwable $e) {
            $exception = $e;

            throw $e;
        } finally {
            if ($this->filterApplyDebugPending) {
                $conditions = [];
                $returned = [];

                try {
                    $conditions = $buildConditions($result);
                } catch (Throwable) {
                }

                if ($exception === null && $result !== null) {
                    try {
                        $returned = $buildReturned($result);
                    } catch (Throwable) {
                    }
                }

                $this->finalizeFilterApplyDebug($screen, $conditions, $returned, $exception);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $conditions
     * @param  array<string, mixed>  $returned
     */
    protected function finalizeFilterApplyDebug(
        string $screen,
        array $conditions,
        array $returned,
        ?Throwable $exception,
    ): void {
        if (! $this->filterApplyDebugPending || ! $this->isFilterApplyDebugEnabled()) {
            return;
        }

        $this->filterApplyDebugPending = false;

        $payload = [
            'screen' => $screen,
            'conditions' => $conditions,
            'queries' => $this->collectFilterApplyQueries(),
            'returned' => $returned,
        ];

        $logger = app(FilterApplyDebugLogger::class);

        if ($exception !== null) {
            $logger->logError($payload, $exception);
        } else {
            $logger->logIfSlow($payload);
        }

        if ($this->isFilterApplyBrowserDebugEnabled()) {
            $this->emitFilterApplyBrowserDebug($payload);
        }
    }

    protected function isFilterApplyDebugEnabled(): bool
    {
        return (bool) config('app.debug') || (bool) config('app.filter_debug_logging');
    }

    protected function isFilterApplyBrowserDebugEnabled(): bool
    {
        return (bool) config('app.debug');
    }

    /**
     * @return list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>
     */
    private function collectFilterApplyQueries(): array
    {
        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'sql' => $entry['query'],
                'bindings' => $entry['bindings'],
                'time_ms' => $entry['time'] ?? null,
            ])
            ->values()
            ->all();

        DB::flushQueryLog();

        return $queries;
    }

    /**
     * @param  array{
     *     screen: string,
     *     conditions: array<string, mixed>,
     *     queries: list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>,
     *     returned: array<string, mixed>
     * }  $payload
     */
    private function emitFilterApplyBrowserDebug(array $payload): void
    {
        $json = Js::from($payload);

        $this->js(<<<JS
            (() => {
                const d = {$json};
                console.groupCollapsed('%c[TheraLink] filter.apply → ' + d.screen, 'color:#207FBF;font-weight:bold');
                console.log('conditions (* = unrestricted)', d.conditions);
                console.table(d.queries.map((q, i) => ({
                    '#': i + 1,
                    time_ms: q.time_ms,
                    sql: q.sql,
                    bindings: JSON.stringify(q.bindings),
                })));
                console.log('queries (raw)', d.queries);
                console.log('returned', d.returned);
                console.groupEnd();
                window.__theralinkLastFilterApply = d;
            })();
        JS);
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $items
     * @return list<int|string>
     */
    protected function filterDebugIds(iterable $items, string $idKey = 'id'): array
    {
        $ids = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $ids[] = $item[$idKey] ?? '';
            } else {
                $ids[] = $item->{$idKey} ?? '';
            }
        }

        return array_values(array_filter($ids, static fn (mixed $id): bool => $id !== '' && $id !== null));
    }
}
