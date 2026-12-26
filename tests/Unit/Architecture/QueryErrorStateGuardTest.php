<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Query Error State Guard
|--------------------------------------------------------------------------
|
| A page that loads data must say so when the load fails. Without this a failed request reads as
| "No therapists found", or a form that never leaves its loading state, with only a passing toast
| to tell them apart. Show <ErrorState onRetry> when `query.isError && query.data === undefined`.
|
*/

test('every page that loads data shows an error state', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/spa/pages';
    $missing = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $path = $file->getPathname();

        if (! str_ends_with($path, '.tsx') || str_contains($path, '.test.') || str_contains($path, '/_dev/')) {
            continue;
        }

        $source = (string) file_get_contents($path);

        if (str_contains($source, 'useQuery(') && ! str_contains($source, '<ErrorState')) {
            $missing[] = substr($path, strlen($root) + 1);
        }
    }

    sort($missing);

    expect($missing)->toBe([], "These pages load data but never show <ErrorState>:\n".implode("\n", $missing));
});
