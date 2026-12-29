<?php

declare(strict_types=1);

/*
 * typescript:transform writes every class in app/Http/Data into one flat module (resources/js/spa/lib/api/generated/api.ts),
 * named by its short class name. Two Data classes with the same short name in different folders produce a duplicate
 * TypeScript type and break the build, so each short name must be unique.
 */
test('every Data class has a short name of its own', function (): void {
    $root = dirname(__DIR__, 3).'/app/Http/Data';
    $byName = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $byName[$file->getBasename('.php')][] = str_replace($root.'/', '', str_replace('\\', '/', $file->getPathname()));
        }
    }

    $duplicates = array_filter($byName, static fn (array $paths): bool => count($paths) > 1);

    expect($duplicates)->toBe([]);
});
