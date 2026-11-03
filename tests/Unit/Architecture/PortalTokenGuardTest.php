<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Portal token guard (F4)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md (section 3.2)
|
| No hex, rgb(), or hsl() color in resources/js/spa tsx files or in
| component CSS, and no --primary (or old --color-primary) declaration outside the token file
| and the portal stylesheets. Every count must be 0.
|
*/

/**
 * Domain canvases (FullCalendar, SurveyJS, pain map) keep their library colors.
 *
 * @return list<string>
 */
function portalTokenCanvasCssBasenames(): array
{
    return [
        'fullcalendar.css',
        'surveyjs-physio.css',
        'painMap.css',
    ];
}

/**
 * @return list<string>
 */
function portalTokenColorFiles(): array
{
    $root = dirname(__DIR__, 3);
    $files = [];
    $canvas = portalTokenCanvasCssBasenames();

    $spa = $root.'/resources/js/spa';
    if (is_dir($spa)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'tsx') {
                $files[] = $file->getPathname();
            }
        }
    }

    $components = $root.'/resources/js/spa/components';
    if (is_dir($components)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($components, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'css') {
                continue;
            }
            if (in_array($file->getBasename(), $canvas, true)) {
                continue;
            }
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

function portalTokenIsAllowedPrimaryFile(string $path): bool
{
    $normalized = str_replace('\\', '/', $path);

    foreach ([
        'resources/js/spa/styles/tokens.css',
        'resources/js/spa/styles/admin.css',
        'resources/js/spa/styles/physio.css',
        'resources/js/spa/styles/patient.css',
        'resources/js/spa/styles/auth.css',
        'resources/js/spa/styles/booking.css',
        'resources/js/spa/styles/public.css',
    ] as $allowed) {
        if (str_ends_with($normalized, $allowed)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string>
 */
function portalTokenPrimaryFiles(): array
{
    $directory = dirname(__DIR__, 3).'/resources/js/spa';
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        if (! in_array($file->getExtension(), ['tsx', 'ts', 'jsx', 'js', 'css'], true)) {
            continue;
        }

        if (portalTokenIsAllowedPrimaryFile($file->getPathname())) {
            continue;
        }

        if (in_array($file->getBasename(), portalTokenCanvasCssBasenames(), true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * @return array{hex: int, functional: int, primary: int}
 */
function portalTokenCounts(): array
{
    $hex = 0;
    $functional = 0;

    foreach (portalTokenColorFiles() as $file) {
        $source = (string) file_get_contents($file);
        $hexFound = preg_match_all('/#(?:[0-9A-Fa-f]{8}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{4}|[0-9A-Fa-f]{3})\b/', $source);
        $rgbFound = preg_match_all('/\brgba?\(/', $source);
        $hslFound = preg_match_all('/\bhsla?\(/', $source);
        $hex += $hexFound === false ? 0 : $hexFound;
        $functional += ($rgbFound === false ? 0 : $rgbFound) + ($hslFound === false ? 0 : $hslFound);
    }

    $primary = 0;
    foreach (portalTokenPrimaryFiles() as $file) {
        $found = preg_match_all('/(?<![\w-])--(?:color-)?primary[\'"]?\s*:/', (string) file_get_contents($file));
        $primary += $found === false ? 0 : $found;
    }

    return [
        'hex' => $hex,
        'functional' => $functional,
        'primary' => $primary,
    ];
}

test('portals use tokens: no color literals and no stray primary declarations', function (): void {
    expect(portalTokenCounts())->toBe(['hex' => 0, 'functional' => 0, 'primary' => 0]);
});
