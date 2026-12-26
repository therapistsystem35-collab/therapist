<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Logical Direction Class Guard
|--------------------------------------------------------------------------
|
| Booking and the site run in Arabic, and the kit they share with the portals runs with them.
| ml-4 stays on the left under dir="rtl"; ms-4 follows the reading direction. Use ms/me, ps/pe,
| text-start/end and rounded-s/e.
|
*/

test('the frontend uses logical direction classes', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js';
    $pattern = '/(?<=[\s"\'`:!])-?(?:(?:ml|mr|pl|pr)-[\w.\[(]|text-(?:left|right)(?=[\s"\'`])|rounded-[lr]-)/';
    $found = [];

    foreach (['spa', 'site'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $path = $file->getPathname();

            if (! str_ends_with($path, '.tsx') || str_contains($path, '.test.')) {
                continue;
            }

            foreach (file($path) ?: [] as $index => $line) {
                if (preg_match($pattern, $line, $match) === 1) {
                    $found[] = substr($path, strlen($root) + 1).':'.($index + 1)." {$match[0]}";
                }
            }
        }
    }

    expect($found)->toBe([], "Physical direction classes do not follow dir=\"rtl\":\n".implode("\n", $found));
});
