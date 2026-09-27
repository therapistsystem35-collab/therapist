<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Support\Js;

/**
 * Builds the browser DevTools script for filter-apply debug payloads.
 * Emission stays on the Livewire host via $this->js(...); this owns the console template only.
 */
final class FilterApplyBrowserDebug
{
    /**
     * @param  array{
     *     screen: string,
     *     conditions: array<string, mixed>,
     *     queries: list<array{sql: string, bindings: list<mixed>, time_ms: float|int|null}>,
     *     returned: array<string, mixed>
     * }  $payload
     */
    public static function script(array $payload): string
    {
        $json = Js::from($payload);

        return <<<JS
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
        JS;
    }
}
