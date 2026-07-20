<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Js;

/**
 * Debug helper for Apply-filters: dumps conditions, SQL, and returned
 * row summaries to Laravel log + the browser DevTools console.
 *
 * Enabled when either:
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
     * @param  array<string, mixed>  $conditions  Normalized filter dimensions (* = unrestricted)
     * @param  array<string, mixed>  $returned    Summary of rows (count, ids, sample)
     */
    protected function flushFilterApplyDebug(string $screen, array $conditions, array $returned): void
    {
        if (! $this->filterApplyDebugPending || ! $this->isFilterApplyDebugEnabled()) {
            return;
        }

        $this->filterApplyDebugPending = false;

        $queries = collect(DB::getQueryLog())
            ->map(static fn (array $entry): array => [
                'sql' => $entry['query'],
                'bindings' => $entry['bindings'],
                'time_ms' => $entry['time'] ?? null,
            ])
            ->values()
            ->all();

        DB::flushQueryLog();

        $payload = [
            'screen' => $screen,
            'conditions' => $conditions,
            'queries' => $queries,
            'returned' => $returned,
        ];

        Log::debug('filter.apply.debug', $payload);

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

    protected function isFilterApplyDebugEnabled(): bool
    {
        return (bool) config('app.debug') || (bool) config('app.filter_debug_logging');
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
