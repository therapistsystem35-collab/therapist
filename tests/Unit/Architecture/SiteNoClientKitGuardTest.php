<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Site: no client kit, no client React (public site parity, brief I)
|--------------------------------------------------------------------------
|
| resources/js/site renders on the server and ships only the enhance/ scripts (vanilla TS). So it imports none of the
| panel kit (@/components), the panel API client (@/lib/api) or a router, and nothing hydrates it:
| no react-router, no react-dom/client, no hydrateRoot. `@/lib/i18n/*` stays allowed: the renderer reads it on the server.
|
*/

/**
 * @return list<string> paths relative to the project root
 */
function siteSourceFiles(): array
{
    $root = dirname(__DIR__, 3).'/';
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root.'resources/js/site', FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            $files[] = str_replace($root, '', str_replace('\\', '/', $file->getPathname()));
        }
    }

    sort($files);

    return $files;
}

it('imports no panel kit, api client, router or client renderer in resources/js/site', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = [];

    foreach (siteSourceFiles() as $path) {
        $source = (string) file_get_contents($root.$path);

        if (preg_match('#(?:from\s+|import\s*\(\s*|import\s+)[\'"](?:@/components(?:/|[\'"])|@/lib/api(?:/|[\'"])|react-router(?:-dom)?(?:/|[\'"])|react-dom/client[\'"])#', $source) === 1) {
            $offenders[] = $path;
        }
    }

    expect(siteSourceFiles())->not->toBeEmpty()
        ->and($offenders)->toBe([]);
});

it('never hydrates the site', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = array_values(array_filter(
        siteSourceFiles(),
        static fn (string $path): bool => str_contains((string) file_get_contents($root.$path), 'hydrateRoot'),
    ));

    expect($offenders)->toBe([]);
});
