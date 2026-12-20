<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| API Contract Guard
|--------------------------------------------------------------------------
|
| Laravel answers through Resources and React calls through lib/api/<panel>/<area>.ts:
| pages and shells never call api.* themselves; API controllers never build a response
| array inline with response()->json(...) and never validate with a literal rule array
| (rules live in a *Rules class under the domain's Requests/).
|
*/

/**
 * @param  list<string>  $extensions
 * @return list<string> "relative/path: hits"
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
            $hits[] = substr($path, strlen($root) + 1).": {$count}";
        }
    }

    sort($hits);

    return $hits;
}

test('pages and shells call the API only through lib/api hooks', function (): void {
    $pattern = '/\bapi\.(get|post|put|patch|delete)\b/';
    $hits = [
        ...apiContractHits('resources/js/spa/pages', ['.ts', '.tsx'], $pattern),
        ...apiContractHits('resources/js/spa/shells', ['.ts', '.tsx'], $pattern),
    ];

    expect($hits)->toBe([], "Move these api.* calls into resources/js/spa/lib/api/<panel>/<area>.ts:\n".implode("\n", $hits));
});

test('API controllers answer through Resources, not inline arrays', function (): void {
    $hits = apiContractHits('app/Http/Controllers/Api', ['.php'], '/response\(\)->json\(/');

    expect($hits)->toBe([], "Answer through a JsonResource or MutationResultResource:\n".implode("\n", $hits));
});

test('API controllers validate through *Rules classes, not literal rule arrays', function (): void {
    $hits = apiContractHits('app/Http/Controllers/Api', ['.php'], '/(->validate\(\s*\[|Validator::make\([^,]+,\s*\[|validator\([^,]+,\s*\[)/');

    expect($hits)->toBe([], "Move these rule arrays into a *Rules class under the domain's Requests/:\n".implode("\n", $hits));
});
