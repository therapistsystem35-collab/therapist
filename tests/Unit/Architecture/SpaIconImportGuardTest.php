<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA icon import guard
|--------------------------------------------------------------------------
|
| The SPA gets every icon from resources/js/spa/components/common/icons. Only that
| folder imports @heroicons/react, and the old path-based Icon / iconPaths
| and RawSvg helpers stay deleted.
|
*/

/**
 * @return list<string> paths relative to the project root
 */
function spaIconSourceFiles(): array
{
    $root = dirname(__DIR__, 3).'/';
    $directory = $root.'resources/js/spa';
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        $files[] = str_replace($root, '', $file->getPathname());
    }

    sort($files);

    return $files;
}

test('only components/common/icons imports @heroicons/react', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = [];

    foreach (spaIconSourceFiles() as $relative) {
        if (str_starts_with($relative, 'resources/js/spa/components/common/icons/')) {
            continue;
        }

        if (preg_match('/from\s+[\'"]@heroicons\/react/', (string) file_get_contents($root.$relative)) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([]);
});

test('the old path-based icon helpers stay deleted', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = [];

    foreach (spaIconSourceFiles() as $relative) {
        if (preg_match('/from\s+[\'"][^\'"]*\/(?:ui\/Icon|iconPaths|RawSvg)[\'"]/', (string) file_get_contents($root.$relative)) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([])
        ->and(file_exists($root.'resources/js/spa/components/ui/Icon.tsx'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/components/ui/iconPaths.ts'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/shells/shared/RawSvg.tsx'))->toBeFalse();
});
