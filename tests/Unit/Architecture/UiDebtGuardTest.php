<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| UI debt guard (Stage 0)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md
|
| The same counts as scripts/ui-debt.sh. A count may go down. It must not
| go up. Stage 11 requires every count to be 0. The ceilings are the
| Stage 2a numbers: the kit no longer emits tm-, fi-, or laralcn- classes,
| and the panel sheets no longer import loading.css or filament-toast.css.
|
| css_lines          newlines under public/css/filament/ (wc -l)
| tm                 tm-* in resources/js/spa *.{tsx,ts,jsx,js}
| fi                 fi-* in that source, plus resources/views/spa*.blade.php
| laralcn            laralcn-* in that source
| page_prefixes      page-only prefixes in resources/js/spa/pages
| filament_imports   @import of public/css/filament in resources/js/spa/styles/*.css
|
| A page-prefix token preceded by "/" is a URL, not a class. pt-4 / pt-px
| is Tailwind spacing, not the patient pt- prefix.
|
*/

/**
 * @return array<string, int>
 */
function uiDebtCeilings(): array
{
    return [
        'css_lines' => 71680,
        'tm' => 1037,
        'fi' => 42,
        'laralcn' => 75,
        'page_prefixes' => 3209,
        'filament_imports' => 103,
    ];
}

function uiDebtRoot(): string
{
    return dirname(__DIR__, 3);
}

/**
 * @return list<string>
 */
function uiDebtCodeFiles(string $directory): array
{
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->isLink()) {
            continue;
        }

        $extension = $file->getExtension();
        if (! in_array($extension, ['tsx', 'ts', 'jsx', 'js'], true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

function uiDebtCountPattern(array $files, string $pattern): int
{
    $count = 0;

    foreach ($files as $file) {
        $found = preg_match_all($pattern, (string) file_get_contents($file));
        $count += $found === false ? 0 : $found;
    }

    return $count;
}

function uiDebtCssLines(string $root): int
{
    $directory = $root.'/public/css/filament';
    if (! is_dir($directory)) {
        return 0;
    }

    $lines = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->isLink()) {
            continue;
        }

        $lines += substr_count((string) file_get_contents($file->getPathname()), "\n");
    }

    return $lines;
}

function uiDebtFilamentImports(string $root): int
{
    $count = 0;

    foreach (glob($root.'/resources/js/spa/styles/*.css') ?: [] as $file) {
        $text = (string) file_get_contents($file);
        foreach (preg_split("/\n/", $text) ?: [] as $line) {
            if (str_contains($line, '@import') && str_contains($line, 'public/css/filament')) {
                $count++;
            }
        }
    }

    return $count;
}

function uiDebtPagePrefixPattern(): string
{
    // Same alternation as scripts/ui-debt.sh. Longest prefix first.
    return '/(?<![A-Za-z0-9_\/])(?:exercises|analytics|therapist|patients|assigned|template|exercise|physio|system|error|login|notif|plans|admin|appt|plan|strg|stg|pcd|pac|tlb|leg|si|mh|ba|td|pt|pp|cd|cl)-[A-Za-z0-9_-]+/';
}

/**
 * @param  list<string>  $files
 */
function uiDebtPagePrefixes(array $files): int
{
    $count = 0;

    foreach ($files as $file) {
        $found = preg_match_all(uiDebtPagePrefixPattern(), (string) file_get_contents($file), $matches);
        if ($found === false || $found === 0) {
            continue;
        }

        foreach ($matches[0] as $token) {
            if (preg_match('/^pt-(?:[0-9]+(?:\.[0-9]+)?|px)$/', $token) === 1) {
                continue;
            }

            $count++;
        }
    }

    return $count;
}

/**
 * @return array<string, int>
 */
function uiDebtCounts(): array
{
    $root = uiDebtRoot();
    $spa = uiDebtCodeFiles($root.'/resources/js/spa');
    $pages = uiDebtCodeFiles($root.'/resources/js/spa/pages');
    $blades = glob($root.'/resources/views/spa*.blade.php') ?: [];

    return [
        'css_lines' => uiDebtCssLines($root),
        'tm' => uiDebtCountPattern($spa, '/\btm-[A-Za-z0-9_-]+/'),
        'fi' => uiDebtCountPattern($spa, '/\bfi-[A-Za-z0-9_-]+/')
            + uiDebtCountPattern($blades, '/\bfi-[A-Za-z0-9_-]+/'),
        'laralcn' => uiDebtCountPattern($spa, '/\blaralcn-[A-Za-z0-9_-]+/'),
        'page_prefixes' => uiDebtPagePrefixes($pages),
        'filament_imports' => uiDebtFilamentImports($root),
    ];
}

/**
 * @return array<string, int>
 */
function uiDebtScriptCounts(): array
{
    $script = uiDebtRoot().'/scripts/ui-debt.sh';
    $output = [];
    $exit = 0;
    exec('bash '.escapeshellarg($script), $output, $exit);

    expect($exit)->toBe(0, "scripts/ui-debt.sh failed:\n".implode("\n", $output));

    $counts = [];
    foreach ($output as $line) {
        if (preg_match('/^(css_lines|tm|fi|laralcn|page_prefixes|filament_imports) (\d+)$/', $line, $match) !== 1) {
            continue;
        }

        $counts[$match[1]] = (int) $match[2];
    }

    return $counts;
}

test('ui debt counts do not rise above the stored ceilings', function (): void {
    $rose = [];

    foreach (uiDebtCounts() as $name => $actual) {
        $ceiling = uiDebtCeilings()[$name];
        if ($actual > $ceiling) {
            $rose[] = "{$name} is {$actual}, ceiling {$ceiling}";
        }
    }

    expect($rose)->toBe([]);
});

test('ui debt script prints the same counts as the php guard', function (): void {
    expect(uiDebtScriptCounts())->toBe(uiDebtCounts());
});
