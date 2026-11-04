<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| React-only frontend debt counters
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md (S0.1).
|
| The same counts as the last five lines of scripts/ui-debt.sh. Keep the
| patterns and file sets of the two in step.
|
| blade_views        *.blade.php files under resources/views
| view_calls         view(), response()->view(), View::make|composer|share|first(),
|                    Route::view(), loadView() in app/ and routes/ (*.php) and bootstrap/*.php
| site_css_lines     newline count of *.css under public/css/ and resources/css/
| dompdf_refs        dompdf (any case) and Pdf:: in app/, config/, routes/ and tests/
|                    (*.php, except tests/Unit/Architecture and this file) plus composer.json
| hardcoded_strings  JSX text with a letter, and literal placeholder|title|aria-label|
|                    alt|label|description="…" props, in resources/js/**\/*.tsx (not *.test.tsx;
|                    TypeScript `> & T<`, `> | T<`, ternaries and `> extends` are not text)
|
*/

const REACT_ONLY_DEBT_NAMES = ['blade_views', 'view_calls', 'site_css_lines', 'dompdf_refs', 'hardcoded_strings'];

const REACT_ONLY_VIEW_CALL_PATTERN = '/(?<!function )(?<![\w$>:|])view\(|response\(\)\s*->view\(|View::(?:make|composer|share|first)\(|Route::view\(|loadView\(/';

const REACT_ONLY_DOMPDF_PATTERN = '/(?i:dompdf)|\bPdf::/';

const REACT_ONLY_JSX_TEXT_PATTERN = '/(?<![=\-])>(?!\s*(?:[|:?,]|&(?!#?\w+;)|extends\b))([^<>{}();=]*[A-Za-z][^<>{}();=]*)<\/?[A-Za-z]/';

const REACT_ONLY_LITERAL_PROP_PATTERN = '/\b(?:placeholder|title|aria-label|alt|label|description)="[^"]*[A-Za-z][^"]*"/';

function reactOnlyDebtRoot(): string
{
    return dirname(__DIR__, 2);
}

/**
 * @return list<string> absolute paths, sorted
 */
function reactOnlyDebtFiles(string $directory, string $suffix): array
{
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), $suffix)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * @param  list<string>  $files
 */
function reactOnlyDebtCount(array $files, string $pattern): int
{
    $count = 0;

    foreach ($files as $file) {
        $found = preg_match_all($pattern, (string) file_get_contents($file));
        $count += $found === false ? 0 : $found;
    }

    return $count;
}

/**
 * @return list<string>
 */
function reactOnlyViewCallFiles(): array
{
    $root = reactOnlyDebtRoot();

    return array_merge(
        reactOnlyDebtFiles($root.'/app', '.php'),
        reactOnlyDebtFiles($root.'/routes', '.php'),
        glob($root.'/bootstrap/*.php') ?: [],
    );
}

/**
 * @return list<string>
 */
function reactOnlyDompdfFiles(): array
{
    $root = reactOnlyDebtRoot();

    $tests = array_values(array_filter(
        reactOnlyDebtFiles($root.'/tests', '.php'),
        static fn (string $file): bool => ! str_starts_with($file, $root.'/tests/Unit/Architecture/')
            && $file !== $root.'/tests/Support/ReactOnlyDebt.php',
    ));

    return array_merge(
        reactOnlyDebtFiles($root.'/app', '.php'),
        reactOnlyDebtFiles($root.'/config', '.php'),
        reactOnlyDebtFiles($root.'/routes', '.php'),
        $tests,
        is_file($root.'/composer.json') ? [$root.'/composer.json'] : [],
    );
}

function reactOnlySiteCssLines(): int
{
    $root = reactOnlyDebtRoot();
    $lines = 0;

    foreach ([$root.'/public/css', $root.'/resources/css'] as $directory) {
        foreach (reactOnlyDebtFiles($directory, '.css') as $file) {
            $lines += substr_count((string) file_get_contents($file), "\n");
        }
    }

    return $lines;
}

function reactOnlyHardcodedStrings(): int
{
    $files = array_values(array_filter(
        reactOnlyDebtFiles(reactOnlyDebtRoot().'/resources/js', '.tsx'),
        static fn (string $file): bool => ! str_ends_with($file, '.test.tsx'),
    ));

    return reactOnlyDebtCount($files, REACT_ONLY_JSX_TEXT_PATTERN)
        + reactOnlyDebtCount($files, REACT_ONLY_LITERAL_PROP_PATTERN);
}

/**
 * @return array<string, int>
 */
function reactOnlyDebtCounts(): array
{
    $root = reactOnlyDebtRoot();

    return [
        'blade_views' => count(reactOnlyDebtFiles($root.'/resources/views', '.blade.php')),
        'view_calls' => reactOnlyDebtCount(reactOnlyViewCallFiles(), REACT_ONLY_VIEW_CALL_PATTERN),
        'site_css_lines' => reactOnlySiteCssLines(),
        'dompdf_refs' => reactOnlyDebtCount(reactOnlyDompdfFiles(), REACT_ONLY_DOMPDF_PATTERN),
        'hardcoded_strings' => reactOnlyHardcodedStrings(),
    ];
}

/**
 * The five React-only counts as printed by scripts/ui-debt.sh.
 *
 * @return array<string, int>
 */
function reactOnlyDebtScriptCounts(): array
{
    $output = [];
    $exit = 0;
    exec('bash '.escapeshellarg(reactOnlyDebtRoot().'/scripts/ui-debt.sh'), $output, $exit);

    if ($exit !== 0) {
        throw new RuntimeException("scripts/ui-debt.sh failed:\n".implode("\n", $output));
    }

    $counts = [];
    foreach ($output as $line) {
        if (preg_match('/^('.implode('|', REACT_ONLY_DEBT_NAMES).') (\d+)$/', $line, $match) === 1) {
            $counts[$match[1]] = (int) $match[2];
        }
    }

    return $counts;
}

/**
 * @return array<string, int>
 */
function reactOnlyDebtCeilings(): array
{
    /** @var array<string, int> */
    return require reactOnlyDebtRoot().'/tests/Unit/Architecture/react-only-ceilings.php';
}
