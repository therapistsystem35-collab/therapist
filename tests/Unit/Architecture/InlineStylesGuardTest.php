<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Inline styles guard (UI standardization, Phase 8)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc ("no inline style="). The Blade version of this guard scanned resources/views,
| which no longer exists; this one scans the React source (defect 11).
|
| Rules, for every .tsx file under resources/js/spa (tests and the dev pages under pages/_dev excluded):
| 1. Pages never use a `style` prop. Layout, spacing and colour come from kit components and tokens.
| 2. A kit file may use one only where the value is computed at run time (a progress width, a chart marker, a CSS
|    variable set from a prop). Each such file is listed below with how many it may hold. A new one needs a reason
|    here, which is the review.
|
| The mail templates (resources/js/mail) are exempt: email clients ignore stylesheets, so they must style inline.
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const INLINE_STYLES_PARITY_EXEMPT_FILES = [
    'resources/js/spa/shells/physio/GlobalPopups.tsx', // physio parity
    // baseline 2026-12-20 (from-play staging): legend dot colors
    'resources/js/spa/pages/physio/AppointmentsPage.tsx',
    'resources/js/spa/pages/physio/patients/case/progress/ProgressLegend.tsx',
];

/**
 * Files that may hold a computed inline style, with the most each may hold.
 *
 * @return array<string, int>
 */
function inlineStyleAllowedFiles(): array
{
    return [
        'components/common/loading/BrandMark.tsx' => 1,        // logo size from a prop
        'components/common/canvas/calendar/CalendarClassic.tsx' => 1, // CSS variable from the online label
        'components/common/canvas/calendar/CalendarShadcn.tsx' => 1, // CSS variable from the online label
        'components/common/canvas/pain-map/PainMapImage.tsx' => 1, // marker position from the point
        'components/common/insights/InsightSplit.tsx' => 1,    // part width from its share of the total
        'components/ui/toggle-group.tsx' => 1,                 // stock shadcn: --gap from spacing
        'components/ui/sidebar.tsx' => 3,                      // stock shadcn: sidebar width variables
        'components/ui/sonner.tsx' => 1,                       // stock shadcn: theme variables
        'components/ui/progress.tsx' => 1,                     // stock shadcn: bar offset from the value
    ];
}

/**
 * The number of `style=` JSX props in a source string.
 */
function countInlineStyleProps(string $source): int
{
    return (int) preg_match_all('/(?<![-:\w.])style=\{/', $source);
}

/**
 * @return array<string, int> file (relative to resources/js/spa) => count, for files with at least one
 */
function inlineStylesInSpa(): array
{
    $root = dirname(__DIR__, 3).'/resources/js/spa';
    $found = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'tsx') {
            continue;
        }

        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        if (str_ends_with($relative, '.test.tsx') || str_starts_with($relative, 'pages/_dev/')) {
            continue;
        }

        $count = countInlineStyleProps((string) file_get_contents($file->getPathname()));

        if ($count > 0) {
            $found[$relative] = $count;
        }
    }

    ksort($found);

    return $found;
}

test('pages never use an inline style prop', function (): void {
    $pages = array_filter(
        inlineStylesInSpa(),
        fn (string $file): bool => str_starts_with($file, 'pages/') && ! in_array('resources/js/spa/'.$file, INLINE_STYLES_PARITY_EXEMPT_FILES, true),
        ARRAY_FILTER_USE_KEY,
    );

    expect($pages)->toBe([], 'Pages must not use style={…}; use a kit component or a token. Found: '.json_encode($pages));
});

test('a kit file uses an inline style only where it is listed, and no more often than listed', function (): void {
    $allowed = inlineStyleAllowedFiles();
    $problems = [];

    foreach (inlineStylesInSpa() as $file => $count) {
        if (in_array('resources/js/spa/'.$file, INLINE_STYLES_PARITY_EXEMPT_FILES, true)) {
            continue;
        }

        $limit = $allowed[$file] ?? 0;

        if ($count > $limit) {
            $problems[] = "$file has $count style prop(s), allowed $limit";
        }
    }

    expect($problems)->toBe([], "Computed inline styles only, and each file listed in inlineStyleAllowedFiles():\n".implode("\n", $problems));
});

test('the allowed list names files that still hold an inline style', function (): void {
    $found = inlineStylesInSpa();
    $stale = array_keys(array_filter(inlineStyleAllowedFiles(), fn (int $limit, string $file): bool => ! isset($found[$file]), ARRAY_FILTER_USE_BOTH));

    expect($stale)->toBe([], 'Remove these from inlineStyleAllowedFiles(): '.implode(', ', $stale));
});

test('the counter sees a style prop and ignores look-alikes', function (): void {
    expect(countInlineStyleProps('<div style={{ width: 4 }} />'))->toBe(1);
    expect(countInlineStyleProps('<div style={style} aria-hidden />'))->toBe(1);
    expect(countInlineStyleProps('<div className="x" />'))->toBe(0);
    expect(countInlineStyleProps('const textStyle = {};'))->toBe(0);
    expect(countInlineStyleProps('const style = { width: 4 };'))->toBe(0);
    expect(countInlineStyleProps('<p data-style={x} />'))->toBe(0);
});
