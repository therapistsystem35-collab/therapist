<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| React-only frontend debt counters
|--------------------------------------------------------------------------
|
| The same counts as the last six lines of scripts/ui-debt.sh. Keep the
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
| hardcoded_props    the copy hardcoded_strings can't see, in resources/js/spa/**\/*.tsx (not
|                    *.test.tsx), after t('…') and tChoice('…') keys are blanked: literal "…" on
|                    other copy props (subtitle, *Label, *Title, …), '…' literals inside a copy
|                    prop's {…}, copy keys in object literals (toast titles, column headers,
|                    breadcrumbs) and clientToast('…'). A literal is copy when it has a letter
|                    and a capital or a space (keys and enum values have neither). One line
|                    each; template literals are not counted.
|
*/

const REACT_ONLY_DEBT_NAMES = ['blade_views', 'view_calls', 'site_css_lines', 'dompdf_refs', 'hardcoded_strings', 'hardcoded_props'];

const REACT_ONLY_VIEW_CALL_PATTERN = '/(?<!function )(?<![\w$>:|])view\(|response\(\)\s*->view\(|View::(?:make|composer|share|first)\(|Route::view\(|loadView\(/';

const REACT_ONLY_DOMPDF_PATTERN = '/(?i:dompdf)|\bPdf::/';

const REACT_ONLY_JSX_TEXT_PATTERN = '/(?<![=\-])>(?!\s*(?:[|:?,]|&(?!#?\w+;)|extends\b))([^<>{}();=]*[A-Za-z][^<>{}();=]*)<\/?[A-Za-z]/';

const REACT_ONLY_LITERAL_PROP_PATTERN = '/\b(?:placeholder|title|aria-label|alt|label|description)="[^"]*[A-Za-z][^"]*"/';

const REACT_ONLY_T_KEY_PATTERN = "/\\b(t|tChoice)\\([ \\t]*'[^'\\n]*'/";

const REACT_ONLY_COPY_PROP_PATTERNS = [
    '/\b(?:subtitle|hint|meta|message|caption|heading|tooltip|delta|[a-z][A-Za-z]*(?:Label|Title|Text|Message|Hint))="(?=[^"\n]*[A-Za-z])(?=[^"\n]*[A-Z ])[^"\n]*"/',
    "/\\b(?:placeholder|title|aria-label|alt|label|description|subtitle|hint|meta|message|caption|heading|tooltip|delta|[a-z][A-Za-z]*(?:Label|Title|Text|Message|Hint))=\\{[^{}\\n]*?'(?=[^'{}\\n]*[A-Za-z])(?=[^'{}\\n]*[A-Z ])[^'{}\\n]*'/",
    "/\\b(?:title|body|label|header|description|subtitle|message|placeholder|hint|busyLabel|confirmLabel|cancelLabel|submitLabel)[ \\t]*:[ \\t]*'(?=[^'\\n]*[A-Za-z])(?=[^'\\n]*[A-Z ])[^'\\n]*'/",
    "/\\bclientToast\\([ \\t]*'(?=[^'\\n]*[A-Za-z])(?=[^'\\n]*[A-Z ])[^'\\n]*'/",
];

// Production parity copies, to be removed when the pages move to the kit.
const REACT_ONLY_PARITY_EXEMPT_FILES = [
    'resources/js/spa/pages/physio/settings/RemindersPreview.tsx', // physio parity
];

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

/**
 * @return list<string>
 */
function reactOnlyTsxFiles(): array
{
    return array_values(array_filter(
        reactOnlyDebtFiles(reactOnlyDebtRoot().'/resources/js', '.tsx'),
        static fn (string $file): bool => ! str_ends_with($file, '.test.tsx'),
    ));
}

function reactOnlyHardcodedStrings(): int
{
    $root = reactOnlyDebtRoot().'/';
    $files = array_values(array_filter(
        reactOnlyTsxFiles(),
        static fn (string $file): bool => ! in_array(str_replace($root, '', $file), REACT_ONLY_PARITY_EXEMPT_FILES, true),
    ));

    return reactOnlyDebtCount($files, REACT_ONLY_JSX_TEXT_PATTERN)
        + reactOnlyDebtCount($files, REACT_ONLY_LITERAL_PROP_PATTERN);
}

function reactOnlyHardcodedPropsIn(string $source): int
{
    $source = (string) preg_replace(REACT_ONLY_T_KEY_PATTERN, '$1(K', $source);
    $count = 0;

    foreach (REACT_ONLY_COPY_PROP_PATTERNS as $pattern) {
        $found = preg_match_all($pattern, $source);
        $count += $found === false ? 0 : $found;
    }

    return $count;
}

function reactOnlyHardcodedProps(): int
{
    $spa = reactOnlyDebtRoot().'/resources/js/spa/';
    $count = 0;

    foreach (array_filter(reactOnlyTsxFiles(), static fn (string $file): bool => str_starts_with($file, $spa)) as $file) {
        $count += reactOnlyHardcodedPropsIn((string) file_get_contents($file));
    }

    return $count;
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
        'hardcoded_props' => reactOnlyHardcodedProps(),
    ];
}

/**
 * The six React-only counts as printed by scripts/ui-debt.sh.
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
