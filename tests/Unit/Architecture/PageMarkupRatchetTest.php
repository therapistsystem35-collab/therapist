<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Page markup ratchets (UI standardization, Phase 8)
|--------------------------------------------------------------------------
|
| Counts of hand-built markup in resources/js/spa/pages that the kit should own. Each count may only fall; the
| ceilings live in page-markup-ceilings.php. Tests and pages/_dev are not counted.
|
| A count above its ceiling fails: use the kit component instead. A count below it also fails, so the ceiling is
| lowered in the same change and the gain cannot be spent again.
|
*/

/**
 * @return list<string> page source files, absolute paths
 */
function pageMarkupFiles(): array
{
    $root = dirname(__DIR__, 3).'/resources/js/spa/pages';
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if ($file->isFile() && $file->getExtension() === 'tsx' && ! str_ends_with($path, '.test.tsx') && ! str_contains($path, '/pages/_dev/')) {
            $files[] = $path;
        }
    }

    sort($files);

    return $files;
}

/**
 * @return array<string, int>
 */
function pageMarkupCounts(): array
{
    $counts = [
        'bare_paragraphs' => 0,
        'bare_spans' => 0,
        'classless_divs' => 0,
        'variant_ternaries' => 0,
        'settings_sections_in_modals' => 0,
    ];

    foreach (pageMarkupFiles() as $path) {
        $source = (string) file_get_contents($path);

        $counts['bare_paragraphs'] += substr_count($source, '<p>');
        $counts['bare_spans'] += substr_count($source, '<span>');
        $counts['classless_divs'] += substr_count($source, '<div>');
        $counts['variant_ternaries'] += (int) preg_match_all('/\bvariant=\{[^}\n]*\?[^}\n]*\}/', $source);

        if (preg_match('/(Modal|Drawer|Sheet)\.tsx$/', $path) === 1) {
            $counts['settings_sections_in_modals'] += substr_count($source, '<SettingsSection');
        }
    }

    return $counts;
}

test('page markup counts match their ceilings', function (): void {
    $ceilings = require __DIR__.'/page-markup-ceilings.php';
    $counts = pageMarkupCounts();

    $over = [];
    $under = [];

    foreach ($ceilings as $name => $ceiling) {
        $now = $counts[$name] ?? 0;

        if ($now > $ceiling) {
            $over[] = "$name is $now, ceiling $ceiling (use the kit component)";
        } elseif ($now < $ceiling) {
            $under[] = "$name is down to $now: lower its ceiling in page-markup-ceilings.php from $ceiling";
        }
    }

    expect($over)->toBe([], implode("\n", $over));
    expect($under)->toBe([], implode("\n", $under));
});
