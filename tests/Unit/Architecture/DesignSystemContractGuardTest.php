<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Design system contract guard (Phase 0 warning list)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/6-design-system-plan.md
|
| Scans resources/js/spa/pages and resources/js/spa/shells for:
|   - a raw <button>, <input>, <select>, or <textarea>
|   - a fi-btn or tm-btn class
|   - className passed to a design-system component
|
| Phase 0 records the current debt in
| docs/[09] Sweid/react-conversion/6-design-system-violations.md.
| The test fails when that file and the code disagree. It does not fail
| because the list is non-empty. Phases 5–7 empty it, one portal at a time.
|
| Stage 2 fails when a file under resources/js/spa/components contains a
| tm-, fi-, or laralcn- class.
|
| Regenerate the file with UPDATE_DESIGN_SYSTEM_REPORT=1.
|
*/

/**
 * @return list<string>
 */
function designSystemComponentNames(): array
{
    return [
        'AdminPageHeader',
        'Alert',
        'Badge',
        'Button',
        'Card',
        'Checkbox',
        'Cluster',
        'ConfirmModal',
        'EmptyState',
        'Field',
        'FormModal',
        'Grid',
        'Input',
        'NationalitySelect',
        'PageHeader',
        'Pagination',
        'PaginationFooter',
        'PaginationNumbered',
        'PhoneCountryInput',
        'PracticeTimezoneInput',
        'RadioGroup',
        'SearchableSelect',
        'Select',
        'Stack',
        'Switch',
        'Table',
        'Tabs',
        'Textarea',
    ];
}

/**
 * @return list<string> absolute paths
 */
function designSystemSourceFiles(): array
{
    $root = dirname(__DIR__, 3);
    $files = [];

    foreach (['resources/js/spa/pages', 'resources/js/spa/shells'] as $relative) {
        $directory = $root.'/'.$relative;
        if (! is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $extension = $file->getExtension();
            if ($extension !== 'tsx' && $extension !== 'ts') {
                continue;
            }

            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

function designSystemOpeningTagEnd(string $source, int $from): int
{
    $length = strlen($source);
    $brace = 0;
    $quote = null;

    for ($index = $from; $index < $length; $index++) {
        $character = $source[$index];

        if ($quote !== null) {
            if ($character === '\\') {
                $index++;

                continue;
            }

            if ($character === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($character === '"' || $character === "'" || $character === '`') {
            $quote = $character;

            continue;
        }

        if ($character === '{') {
            $brace++;

            continue;
        }

        if ($character === '}') {
            $brace = max(0, $brace - 1);

            continue;
        }

        if ($character === '>' && $brace === 0) {
            return $index;
        }
    }

    return $length - 1;
}

function designSystemLineNumber(string $source, int $offset): int
{
    return substr_count($source, "\n", 0, $offset) + 1;
}

/**
 * Offset of a direct `className` attribute on the opening tag.
 * A className inside a nested element (`meta={<span className=...>}`) does not count.
 */
function designSystemDirectClassNameOffset(string $slice): ?int
{
    $length = strlen($slice);
    $brace = 0;
    $quote = null;

    for ($index = 0; $index < $length; $index++) {
        $character = $slice[$index];

        if ($quote !== null) {
            if ($character === '\\') {
                $index++;

                continue;
            }

            if ($character === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($character === '"' || $character === "'" || $character === '`') {
            $quote = $character;

            continue;
        }

        if ($character === '{') {
            $brace++;

            continue;
        }

        if ($character === '}') {
            $brace = max(0, $brace - 1);

            continue;
        }

        if ($brace !== 0 || $character !== 'c') {
            continue;
        }

        if (preg_match('/\GclassName\s*=/', $slice, $match, 0, $index) === 1) {
            return $index;
        }
    }

    return null;
}

/**
 * @return list<array{file: string, line: int, message: string}>
 */
function designSystemViolations(): array
{
    $root = dirname(__DIR__, 3);
    $names = implode('|', designSystemComponentNames());
    $tagPattern = '/<('.$names.')\b/';
    $rawPattern = '/<(button|input|select|textarea)\b/';
    $classPattern = '/\b(fi-btn|tm-btn)\b/';
    $violations = [];

    foreach (designSystemSourceFiles() as $path) {
        $source = file_get_contents($path);
        if ($source === false) {
            continue;
        }

        $file = str_replace($root.'/', '', $path);

        $rawMatches = [];
        if (preg_match_all($rawPattern, $source, $rawMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($rawMatches[0] as $index => $match) {
                $tag = $rawMatches[1][$index][0];
                $violations[] = [
                    'file' => $file,
                    'line' => designSystemLineNumber($source, $match[1]),
                    'message' => 'raw <'.$tag.'>',
                ];
            }
        }

        $classMatches = [];
        if (preg_match_all($classPattern, $source, $classMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($classMatches[1] as $match) {
                $violations[] = [
                    'file' => $file,
                    'line' => designSystemLineNumber($source, $match[1]),
                    'message' => 'class '.$match[0],
                ];
            }
        }

        $tagMatches = [];
        if (preg_match_all($tagPattern, $source, $tagMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($tagMatches[0] as $index => $match) {
                $end = designSystemOpeningTagEnd($source, $match[1]);
                $slice = substr($source, $match[1], $end - $match[1]);
                $classNameOffset = designSystemDirectClassNameOffset($slice);

                if ($classNameOffset === null) {
                    continue;
                }

                $component = $tagMatches[1][$index][0];
                $violations[] = [
                    'file' => $file,
                    'line' => designSystemLineNumber($source, $match[1] + $classNameOffset),
                    'message' => '<'.$component.'> passes className',
                ];
            }
        }
    }

    $seen = [];
    $unique = [];

    foreach ($violations as $violation) {
        $key = $violation['file']."\0".$violation['line']."\0".$violation['message'];
        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $unique[] = $violation;
    }

    usort($unique, function (array $left, array $right): int {
        return [$left['file'], $left['line'], $left['message']] <=> [$right['file'], $right['line'], $right['message']];
    });

    return $unique;
}

/**
 * @param  list<array{file: string, line: int, message: string}>  $violations
 */
function designSystemReport(array $violations): string
{
    $lines = [
        '# Design system warning list',
        '',
        'Phase 0 record of every current violation under `resources/js/spa/pages` and `resources/js/spa/shells`. The test fails when this file and the code disagree. It does not fail because these lines exist. Phases 5–7 empty the list, one portal at a time.',
        '',
        'Rules: a raw `<button>`, `<input>`, `<select>`, or `<textarea>`; a `fi-btn` or `tm-btn` class; `className` passed to a design-system component.',
        '',
        'Scanner: `tests/Unit/Architecture/DesignSystemContractGuardTest.php`. Plan: `6-design-system-plan.md`.',
        '',
        'Count: '.count($violations),
        '',
    ];

    $current = null;

    foreach ($violations as $violation) {
        if ($violation['file'] !== $current) {
            $current = $violation['file'];
            $lines[] = '## `'.$current.'`';
            $lines[] = '';
        }

        $lines[] = '- L'.$violation['line'].' '.$violation['message'];
    }

    $lines[] = '';

    return implode("\n", $lines);
}

test('patient pages contain no raw controls', function (): void {
    $violations = array_values(array_filter(
        designSystemViolations(),
        fn (array $violation): bool => str_starts_with($violation['file'], 'resources/js/spa/pages/patient/'),
    ));

    expect($violations)->toBe([]);
});

/**
 * @return list<string> absolute paths under pages/patient
 */
function designSystemPatientPageFiles(): array
{
    return designSystemPageFilesUnder('resources/js/spa/pages/patient');
}

/**
 * @return list<string> absolute paths under pages/physio
 */
function designSystemPhysioPageFiles(): array
{
    return designSystemPageFilesUnder('resources/js/spa/pages/physio');
}

/**
 * @return list<string> absolute paths under pages/admin
 */
function designSystemAdminPageFiles(): array
{
    return designSystemPageFilesUnder('resources/js/spa/pages/admin');
}

/**
 * @return list<string> absolute paths under a repo-relative directory
 */
function designSystemPageFilesUnder(string $relativeDirectory): array
{
    $directory = dirname(__DIR__, 3).'/'.$relativeDirectory;
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! in_array($file->getExtension(), ['tsx', 'ts'], true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * Layout utilities a migrated page may still write on a plain element.
 *
 * @see docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md §3
 */
function designSystemPageLayoutClassAllowed(string $token): bool
{
    return (bool) preg_match(
        '/^(?:flex|flex-col|flex-wrap|grid|grid-cols-\S+|md:grid-cols-\S+|lg:grid-cols-\S+|col-span-\S+|gap-\S+|items-\S+|justify-\S+|min-w-0|w-full|hidden|md:block|md:hidden|sr-only)$/',
        $token,
    );
}

test('patient pages do not use tm-, fi-, laralcn-, or patient page prefixes', function (): void {
    $pattern = '/\b(?:tm|fi|laralcn|pt|cd|td|ba|notif)-[A-Za-z0-9_-]+/';
    $hits = [];

    foreach (designSystemPatientPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        foreach ($lines as $index => $line) {
            if (preg_match_all($pattern, $line, $matches) < 1) {
                continue;
            }

            foreach (array_unique($matches[0]) as $token) {
                if (preg_match('/^pt-(?:[0-9]+(?:\.[0-9]+)?|px)$/', $token) === 1) {
                    continue;
                }

                $hits[] = $relative.':'.($index + 1).' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('patient pages only use layout allowlist classNames', function (): void {
    $hits = [];

    foreach (designSystemPatientPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/className\s*=\s*(?:\{`([^`]*)`\}|"([^"]*)"|\'([^\']*)\'|\{"([^"]*)"\})/', $source, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $value = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]));
            foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                if ($token === '' || designSystemPageLayoutClassAllowed($token)) {
                    continue;
                }

                $hits[] = $relative.' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('physio pages and shells contain no raw controls', function (): void {
    $violations = array_values(array_filter(
        designSystemViolations(),
        fn (array $violation): bool => str_starts_with($violation['file'], 'resources/js/spa/pages/physio/')
            || str_starts_with($violation['file'], 'resources/js/spa/shells/physio/'),
    ));

    expect($violations)->toBe([]);
});

test('physio pages do not use tm-, fi-, laralcn-, or physio page prefixes', function (): void {
    $pattern = '/\b(?:tm|fi|laralcn|physio|pcd|pp|si|mh|pac|stg|plans|appt|bkset|leg)-[A-Za-z0-9_-]+/';
    $hits = [];

    foreach (designSystemPhysioPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        foreach ($lines as $index => $line) {
            if (preg_match_all($pattern, $line, $matches) < 1) {
                continue;
            }

            foreach (array_unique($matches[0]) as $token) {
                if (str_starts_with($token, 'physio-dashboard')) {
                    continue;
                }

                $hits[] = $relative.':'.($index + 1).' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('physio pages only use layout allowlist classNames', function (): void {
    $hits = [];

    foreach (designSystemPhysioPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/className\s*=\s*(?:\{`([^`]*)`\}|"([^"]*)"|\'([^\']*)\'|\{"([^"]*)"\})/', $source, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $value = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]));
            foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                if ($token === '' || designSystemPageLayoutClassAllowed($token)) {
                    continue;
                }

                $hits[] = $relative.' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('admin pages do not use tm-, fi-, laralcn-, or admin page prefixes', function (): void {
    $pattern = '/(?<![A-Za-z0-9_\/])(?:tm|fi|laralcn|admin|pcd|plan|plans|system|error|therapist|exercise|exercises|strg|analytics|patients|template|assigned)-[A-Za-z0-9_-]+/';
    $hits = [];

    foreach (designSystemAdminPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        foreach ($lines as $index => $line) {
            if (preg_match_all($pattern, $line, $matches) < 1) {
                continue;
            }

            foreach (array_unique($matches[0]) as $token) {
                if (str_starts_with($token, 'admin-dashboard')) {
                    continue;
                }

                $hits[] = $relative.':'.($index + 1).' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('admin pages only use layout allowlist classNames', function (): void {
    $hits = [];

    foreach (designSystemAdminPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/className\s*=\s*(?:\{`([^`]*)`\}|"([^"]*)"|\'([^\']*)\'|\{"([^"]*)"\})/', $source, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $value = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]));
            foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                if ($token === '' || designSystemPageLayoutClassAllowed($token)) {
                    continue;
                }

                $hits[] = $relative.' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

/**
 * @return list<string>
 */
function designSystemStageEightPageFiles(): array
{
    return array_values(array_merge(
        designSystemPageFilesUnder('resources/js/spa/pages/auth'),
        designSystemPageFilesUnder('resources/js/spa/pages/booking'),
        designSystemPageFilesUnder('resources/js/spa/pages/public'),
        designSystemPageFilesUnder('resources/js/spa/pages/_dev'),
    ));
}

test('auth booking public and _dev pages do not use tm-, fi-, laralcn-, or stage-8 page prefixes in classNames', function (): void {
    $pattern = '/\b(?:tm|fi|laralcn|login|tlb|error|pt)-[A-Za-z0-9_-]+/';
    $hits = [];

    foreach (designSystemStageEightPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/className\s*=\s*(?:\{`([^`]*)`\}|"([^"]*)"|\'([^\']*)\'|\{"([^"]*)"\})/', $source, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $value = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]));
            foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                if ($token === '' || preg_match('/^pt-(?:[0-9]+(?:\.[0-9]+)?|px)$/', $token) === 1) {
                    continue;
                }

                if (preg_match($pattern, $token) === 1) {
                    $hits[] = $relative.' '.$token;
                }
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('auth booking public and _dev pages only use layout allowlist classNames', function (): void {
    $hits = [];

    foreach (designSystemStageEightPageFiles() as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/className\s*=\s*(?:\{`([^`]*)`\}|"([^"]*)"|\'([^\']*)\'|\{"([^"]*)"\})/', $source, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $value = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]));
            foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                if ($token === '' || designSystemPageLayoutClassAllowed($token)) {
                    continue;
                }

                $hits[] = $relative.' '.$token;
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('pages size icons through the kit, not on the Heroicon', function (): void {
    $hits = [];

    foreach (designSystemPageFilesUnder('resources/js/spa/pages') as $path) {
        $source = (string) file_get_contents($path);
        $relative = str_replace(dirname(__DIR__, 3).'/', '', $path);

        if (preg_match_all('/<([A-Z][A-Za-z0-9]*Icon)\b[^<>]*?\s(className|width|height|style)=/', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $line = substr_count(substr($source, 0, $match[0][1]), "\n") + 1;
            $hits[] = $relative.':'.$line.' '.$match[1][0].' '.$match[2][0];
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});

test('design system warning list matches the current pages and shells', function (): void {
    $report = designSystemReport(designSystemViolations());
    $path = dirname(__DIR__, 3).'/docs/[09] Sweid/react-conversion/6-design-system-violations.md';

    if (getenv('UPDATE_DESIGN_SYSTEM_REPORT') === '1') {
        file_put_contents($path, $report);
    }

    $recorded = is_file($path) ? (string) file_get_contents($path) : '';

    expect($recorded)->toBe($report);
});

test('admin auth booking and public screens use the design system controls', function (): void {
    $prefixes = [
        'resources/js/spa/pages/admin/',
        'resources/js/spa/pages/auth/',
        'resources/js/spa/pages/booking/',
        'resources/js/spa/pages/public/',
        'resources/js/spa/shells/AdminShell.tsx',
        'resources/js/spa/shells/admin/',
    ];

    $left = array_values(array_filter(
        designSystemViolations(),
        function (array $violation) use ($prefixes): bool {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($violation['file'], $prefix)) {
                    return true;
                }
            }

            return false;
        },
    ));

    expect($left)->toBe([]);
});

/**
 * @return list<string> absolute paths
 */
function designSystemComponentFiles(): array
{
    $directory = dirname(__DIR__, 3).'/resources/js/spa/components';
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

        if (! in_array($file->getExtension(), ['tsx', 'ts', 'css'], true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * tm-, fi-, and laralcn- class tokens under components/.
 *
 * @return list<string>
 */
function designSystemLegacyComponentClasses(): array
{
    return designSystemLegacyClassHits(designSystemComponentFiles());
}

test('components do not use tm-, fi-, or laralcn- classes', function (): void {
    expect(designSystemLegacyComponentClasses())->toBe([]);
});

/**
 * @return list<string> absolute paths
 */
function designSystemShellFiles(): array
{
    $directory = dirname(__DIR__, 3).'/resources/js/spa/shells';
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

        if (! in_array($file->getExtension(), ['tsx', 'ts'], true)) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * @param  list<string>  $paths
 * @return list<string>
 */
function designSystemLegacyClassHits(array $paths): array
{
    $root = dirname(__DIR__, 3).'/';
    $pattern = '/\b(?:tm|fi|laralcn)-[A-Za-z0-9_-]+/';
    $hits = [];

    foreach ($paths as $path) {
        $source = (string) file_get_contents($path);
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];

        foreach ($lines as $index => $line) {
            $matches = [];
            if (preg_match_all($pattern, $line, $matches) < 1) {
                continue;
            }

            $relative = str_replace($root, '', $path);
            foreach (array_unique($matches[0]) as $token) {
                $hits[] = $relative.':'.($index + 1).' '.$token;
            }
        }
    }

    sort($hits);

    return $hits;
}

test('shells do not use tm-, fi-, or laralcn- classes', function (): void {
    expect(designSystemLegacyClassHits(designSystemShellFiles()))->toBe([]);
});

test('shells contain no raw controls', function (): void {
    $violations = array_values(array_filter(
        designSystemViolations(),
        fn (array $violation): bool => str_starts_with($violation['file'], 'resources/js/spa/shells/'),
    ));

    expect($violations)->toBe([]);
});
