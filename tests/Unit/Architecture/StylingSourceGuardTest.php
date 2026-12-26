<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Styling source guard (CSS -> Tailwind conversion track, report mode)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rule 5) and docs/najdi/audits/react-css-to-tailwind-recon.md.
|
| Scope: every .css file under resources/js/spa and resources/js/documents, except the public site sheets
| (spa/styles/site/**, site.css, site-chrome.css). Counts per file live in styling-source-ceilings.php and may only
| fall. Like PageMarkupRatchetTest, a count above its ceiling fails (convert to Tailwind) and a count below it
| fails too (lower the ceiling in the same change).
|
| A rule block counts as "styling_rules" unless it is allowed by type: inside @font-face, @keyframes, @theme,
| @custom-variant, @utility or @property; all custom properties; aimed only at third party internals (FullCalendar,
| SurveyJS) or at the SurveyJS section header (`.tpl-survey-section*`: PHP prints those classes inside the survey JSON,
| SurveyJsTemplateMapper.php:479, so the markup cannot carry utilities from the frontend); or an html/body rule toggled by a class.
|
*/

const STYLING_SOURCE_NON_COUNTED_AT_RULES = [
    'font-face', 'keyframes', '-webkit-keyframes', 'theme', 'custom-variant', 'utility', 'property',
];

function stylingSourceRoot(): string
{
    return dirname(__DIR__, 3);
}

/**
 * @return list<string> css files, relative to stylingSourceRoot()
 */
function stylingSourceCssFiles(): array
{
    $files = [];

    foreach (['resources/js/spa', 'resources/js/documents'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(stylingSourceRoot().'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'css') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(stylingSourceRoot()) + 1));

            if (str_starts_with($relative, 'resources/js/spa/styles/site/')
                || $relative === 'resources/js/spa/styles/site.css'
                || $relative === 'resources/js/spa/styles/site-chrome.css') {
                continue;
            }

            $files[] = $relative;
        }
    }

    sort($files);

    return $files;
}

/**
 * Index of the `}` that closes the `{` at $open (strings and parentheses aware), or the end of the source.
 */
function stylingSourceClosingBrace(string $css, int $open): int
{
    $depth = 0;
    $quote = null;
    $length = strlen($css);

    for ($i = $open; $i < $length; $i++) {
        $char = $css[$i];

        if ($quote !== null) {
            if ($char === '\\') {
                $i++;
            } elseif ($char === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($char === '"' || $char === "'") {
            $quote = $char;
        } elseif ($char === '{') {
            $depth++;
        } elseif ($char === '}') {
            $depth--;

            if ($depth === 0) {
                return $i;
            }
        }
    }

    return $length;
}

/**
 * Splits on a separator that is outside parentheses and quotes.
 *
 * @return list<string>
 */
function stylingSourceSplit(string $text, string $separator): array
{
    $parts = [];
    $current = '';
    $depth = 0;
    $quote = null;

    foreach (str_split($text) as $char) {
        if ($quote !== null) {
            $quote = $char === $quote ? null : $quote;
        } elseif ($char === '"' || $char === "'") {
            $quote = $char;
        } elseif ($char === '(') {
            $depth++;
        } elseif ($char === ')') {
            $depth--;
        } elseif ($char === $separator && $depth === 0) {
            $parts[] = $current;
            $current = '';

            continue;
        }

        $current .= $char;
    }

    $parts[] = $current;

    return $parts;
}

/**
 * @return array{styling_rules: int, hex: int, apply: int}
 */
function stylingSourceCounts(string $css): array
{
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $counts = ['styling_rules' => 0, 'hex' => 0, 'apply' => substr_count($css, '@apply')];

    stylingSourceWalk($css, $counts);

    return $counts;
}

/**
 * @param  array{styling_rules: int, hex: int, apply: int}  $counts
 */
function stylingSourceWalk(string $css, array &$counts): void
{
    $length = strlen($css);
    $position = 0;

    while ($position < $length) {
        $open = strpos($css, '{', $position);
        $semicolon = strpos($css, ';', $position);

        if ($open === false) {
            return;
        }

        // A statement without a block (`@import ...;`, `@custom-variant dark (...);`).
        if ($semicolon !== false && $semicolon < $open) {
            $position = $semicolon + 1;

            continue;
        }

        $prelude = trim(substr($css, $position, $open - $position));
        $close = stylingSourceClosingBrace($css, $open);
        $body = substr($css, $open + 1, $close - $open - 1);
        $position = $close + 1;

        if (str_starts_with($prelude, '@')) {
            $name = strtolower((string) preg_replace('/^@([\w-]+).*$/s', '$1', $prelude));

            if (! in_array($name, STYLING_SOURCE_NON_COUNTED_AT_RULES, true)) {
                stylingSourceWalk($body, $counts);
            }

            continue;
        }

        stylingSourceRule($prelude, $body, $counts);
    }
}

/**
 * @param  array{styling_rules: int, hex: int, apply: int}  $counts
 */
function stylingSourceRule(string $selector, string $body, array &$counts): void
{
    // CSS nesting: the nested blocks are rules of their own, the rest are this rule's declarations.
    while (($open = strpos($body, '{')) !== false) {
        $start = (int) strrpos(substr($body, 0, $open), ';');
        $start = $start === 0 && ! str_starts_with($body, ';') ? 0 : $start + 1;
        $close = stylingSourceClosingBrace($body, $open);

        stylingSourceRule(trim(substr($body, $start, $open - $start)), substr($body, $open + 1, $close - $open - 1), $counts);
        $body = substr($body, 0, $start).substr($body, $close + 1);
    }

    $declarations = [];

    foreach (stylingSourceSplit($body, ';') as $declaration) {
        if (trim($declaration) !== '' && str_contains($declaration, ':')) {
            [$property, $value] = explode(':', $declaration, 2);
            $declarations[] = [trim($property), $value];
        }
    }

    $selectors = array_map('trim', stylingSourceSplit($selector, ','));

    $customOnly = array_all($declarations, fn (array $d): bool => str_starts_with($d[0], '--'));
    $thirdParty = array_all($selectors, fn (string $s): bool => preg_match('/\.(?:fc-|sd-|sv-|svc-|tpl-survey-section)|\.fc(?:\s|$)/', $s) === 1);
    $toggled = array_all($selectors, fn (string $s): bool => preg_match('/^(?:html|body)\.[\w-]/', $s) === 1);

    if ($customOnly || $thirdParty || $toggled) {
        return;
    }

    $counts['styling_rules']++;

    foreach ($declarations as [$property, $value]) {
        if (str_starts_with($property, '--')) {
            continue;
        }

        $counts['hex'] += (int) preg_match_all('/#(?:[0-9A-Fa-f]{8}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{4}|[0-9A-Fa-f]{3})\b/', $value)
            + (int) preg_match_all('/\brgba?\(/', $value)
            + (int) preg_match_all('/\bhsla?\(/', $value);
    }
}

/**
 * @return list<string> ts and tsx files under resources/js without tests, relative to stylingSourceRoot()
 */
function stylingSourceScriptFiles(string $dir, bool $tsxOnly): array
{
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(stylingSourceRoot().'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(stylingSourceRoot()) + 1));
        $extensions = $tsxOnly ? ['tsx'] : ['ts', 'tsx'];

        if (! $file->isFile() || ! in_array($file->getExtension(), $extensions, true)
            || preg_match('/\.test\.tsx?$/', $relative) === 1 || str_contains($relative, '/pages/_dev/')) {
            continue;
        }

        $files[] = $relative;
    }

    sort($files);

    return $files;
}

/**
 * @return array<string, int> file => number of lines importing a .css file
 */
function stylingSourceCssImports(): array
{
    $found = [];

    foreach (stylingSourceScriptFiles('resources/js', false) as $relative) {
        $count = (int) preg_match_all('/^.*(?:\bimport |\bfrom )[\'"][^\'"]+\.css(?:\?[a-z]+)?[\'"].*$/m', (string) file_get_contents(stylingSourceRoot().'/'.$relative));

        if ($count > 0) {
            $found[$relative] = $count;
        }
    }

    return $found;
}

/**
 * The number of `style={{ ... }}` props whose object holds only literal values (strings, numbers, booleans).
 * Anything else (identifiers, template strings, spreads, casts) counts as dynamic.
 */
function stylingSourceStaticInlineStyles(string $source): int
{
    $static = 0;
    $offset = 0;

    while (preg_match('/(?<![-:\w.])style=\{\{/', $source, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $open = $match[0][1] + strlen($match[0][0]) - 1;
        $close = stylingSourceClosingBrace($source, $open);
        $offset = $open + 1;

        $inner = substr($source, $open + 1, $close - $open - 1);
        $inner = (string) preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"/', 'S', $inner);
        $inner = (string) preg_replace('/(?:S|[A-Za-z_]\w*)\s*:/', '', $inner);
        $inner = (string) preg_replace('/\bS\b|-?\d+(?:\.\d+)?|\btrue\b|\bfalse\b|[\s,]/', '', $inner);

        if ($inner === '') {
            $static++;
        }
    }

    return $static;
}

/**
 * @return array<string, int> tsx file => static inline styles, for files with at least one
 */
function stylingSourceStaticInlineMap(): array
{
    $found = [];

    foreach (stylingSourceScriptFiles('resources/js/spa', true) as $relative) {
        $count = stylingSourceStaticInlineStyles((string) file_get_contents(stylingSourceRoot().'/'.$relative));

        if ($count > 0) {
            $found[$relative] = $count;
        }
    }

    return $found;
}

/**
 * Compares a measured map with its ceiling map in both directions.
 *
 * @param  array<string, int>  $actual
 * @param  array<string, int>  $ceilings
 * @return list<string> problems
 */
function stylingSourceCompare(string $metric, array $actual, array $ceilings): array
{
    $problems = [];

    foreach (array_unique([...array_keys($actual), ...array_keys($ceilings)]) as $file) {
        $now = $actual[$file] ?? 0;
        $ceiling = $ceilings[$file] ?? 0;

        if ($now > $ceiling) {
            $problems[] = "$file: $metric is $now, ceiling $ceiling (convert to Tailwind, see theralink.mdc SPA UI rule 5)";
        } elseif ($now < $ceiling) {
            $problems[] = "$file: $metric is down to $now, lower the ceiling to $now in the same change";
        }
    }

    return $problems;
}

test('every css file under the spa is on the styling list', function (): void {
    $listed = array_keys((require __DIR__.'/styling-source-ceilings.php')['files']);
    $present = stylingSourceCssFiles();

    $new = array_values(array_diff($present, $listed));
    $stale = array_values(array_diff($listed, $present));

    expect($new)->toBe([], 'new css file, style with Tailwind instead: '.implode(', ', $new));
    expect($stale)->toBe([], 'listed file no longer exists, remove its entry: '.implode(', ', $stale));
});

test('styling rule counts match their ceilings', function (): void {
    $ceilings = (require __DIR__.'/styling-source-ceilings.php')['files'];
    $problems = [];

    foreach (stylingSourceCssFiles() as $file) {
        if (! isset($ceilings[$file])) {
            continue;
        }

        $counts = stylingSourceCounts((string) file_get_contents(stylingSourceRoot().'/'.$file));

        foreach (['styling_rules', 'hex', 'apply'] as $metric) {
            $problems = [...$problems, ...stylingSourceCompare($metric, [$file => $counts[$metric]], [$file => $ceilings[$file][$metric] ?? 0])];
        }
    }

    expect($problems)->toBe([], implode("\n", $problems));
});

test('no css file uses @apply', function (): void {
    $apply = 0;

    foreach (stylingSourceCssFiles() as $file) {
        $apply += stylingSourceCounts((string) file_get_contents(stylingSourceRoot().'/'.$file))['apply'];
    }

    expect($apply)->toBe(0, '@apply is not allowed, write the utilities in the component');
});

test('css is imported only from the listed files', function (): void {
    $ceilings = (require __DIR__.'/styling-source-ceilings.php')['css_imports'];
    $problems = stylingSourceCompare('css imports', stylingSourceCssImports(), $ceilings);

    expect($problems)->toBe([], implode("\n", $problems));
});

test('kit and shell files have no static inline style', function (): void {
    $ceilings = (require __DIR__.'/styling-source-ceilings.php')['static_inline_styles'];
    $problems = stylingSourceCompare('static inline styles', stylingSourceStaticInlineMap(), $ceilings);

    expect($problems)->toBe([], implode("\n", $problems));
});

test('the styling counter classifies rules', function (): void {
    $css = <<<'CSS'
    /* .z { color: #000 } */
    @font-face { font-family: X; src: url(x.woff2); }
    @keyframes spin { from { opacity: 0 } to { opacity: 1 } }
    :root { --a: #fff; --b: 1px; }
    .fc-event { color: #123456; }
    html.foo { overflow: hidden; }
    .a { color: #fff; }
    @media (min-width: 1px) { .b { padding: 0; } }
    CSS;

    expect(stylingSourceCounts($css))->toBe(['styling_rules' => 2, 'hex' => 1, 'apply' => 0]);
    expect(stylingSourceCounts('.a { @apply flex; }')['apply'])->toBe(1);
    expect(stylingSourceStaticInlineStyles("<a style={{ width: 4, color: 'red' }} /><b style={{ width: w }} />"))->toBe(1);
});
