<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| API Contract Guard
|--------------------------------------------------------------------------
|
| Laravel answers through Resources and React calls through lib/api/<panel>/<area>.ts.
| Pages and shells never call api.* themselves; API controllers never build a response
| array inline with response()->json(...).
|
| api-contract-baseline.php lists the files that still do, with their count. A file may
| only go down; a file missing from the list must be clean. When an area is migrated,
| delete its entries.
|
*/

const API_CONTRACT_PAGE_CALL = '/\bapi\.(get|post|put|patch|delete)\b/';
const API_CONTRACT_INLINE_JSON = '/response\(\)->json\(/';

/**
 * @return array<string, int> relative path => hits
 */
function apiContractHits(string $dir, array $extensions, string $pattern): array
{
    $root = dirname(__DIR__, 3);
    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $path = $file->getPathname();
        $matchesExtension = array_filter($extensions, static fn (string $ext): bool => str_ends_with($path, $ext)) !== [];

        if (! $matchesExtension || str_contains($path, '.test.')) {
            continue;
        }

        $count = preg_match_all($pattern, (string) file_get_contents($path));

        if ($count > 0) {
            $hits[substr($path, strlen($root) + 1)] = $count;
        }
    }

    ksort($hits);

    return $hits;
}

/**
 * @param  array<string, int>  $hits
 * @param  array<string, int>  $baseline
 * @return list<string>
 */
function apiContractRegressions(array $hits, array $baseline): array
{
    $regressions = [];

    foreach ($hits as $file => $count) {
        $allowed = $baseline[$file] ?? 0;

        if ($count > $allowed) {
            $regressions[] = "{$file}: {$count} (allowed {$allowed})";
        }
    }

    return $regressions;
}

/**
 * @return array{pages: array<string, int>, controllers: array<string, int>}
 */
function apiContractBaseline(): array
{
    /** @var array{pages: array<string, int>, controllers: array<string, int>} */
    return require __DIR__.'/api-contract-baseline.php';
}

test('pages and shells call the API only through lib/api hooks', function (): void {
    $hits = [
        ...apiContractHits('resources/js/spa/pages', ['.ts', '.tsx'], API_CONTRACT_PAGE_CALL),
        ...apiContractHits('resources/js/spa/shells', ['.ts', '.tsx'], API_CONTRACT_PAGE_CALL),
    ];

    $regressions = apiContractRegressions($hits, apiContractBaseline()['pages']);

    expect($regressions)->toBe([], "Move these api.* calls into resources/js/spa/lib/api/<panel>/<area>.ts:\n".implode("\n", $regressions));
});

test('API controllers answer through Resources, not inline arrays', function (): void {
    $hits = apiContractHits('app/Http/Controllers/Api', ['.php'], API_CONTRACT_INLINE_JSON);

    $regressions = apiContractRegressions($hits, apiContractBaseline()['controllers']);

    expect($regressions)->toBe([], "Answer through a JsonResource or MutationResultResource:\n".implode("\n", $regressions));
});

test('the baseline lists no file that is already clean or gone', function (): void {
    $baseline = apiContractBaseline();
    $pages = [
        ...apiContractHits('resources/js/spa/pages', ['.ts', '.tsx'], API_CONTRACT_PAGE_CALL),
        ...apiContractHits('resources/js/spa/shells', ['.ts', '.tsx'], API_CONTRACT_PAGE_CALL),
    ];
    $controllers = apiContractHits('app/Http/Controllers/Api', ['.php'], API_CONTRACT_INLINE_JSON);

    $stale = [];

    foreach (['pages' => $pages, 'controllers' => $controllers] as $kind => $hits) {
        foreach ($baseline[$kind] as $file => $allowed) {
            if (($hits[$file] ?? 0) < $allowed) {
                $stale[] = "{$file}: allowed {$allowed}, now ".($hits[$file] ?? 0);
            }
        }
    }

    expect($stale)->toBe([], "Lower or delete these baseline entries in api-contract-baseline.php:\n".implode("\n", $stale));
});
