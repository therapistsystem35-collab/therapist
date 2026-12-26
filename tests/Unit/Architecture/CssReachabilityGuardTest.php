<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CSS Reachability Guard
|--------------------------------------------------------------------------
|
| A stylesheet fails silently: a var() with no definition drops its declaration, and a selector
| for a class nothing renders simply never matches. Both happened when the panel CSS was
| deleted and the appointments page was rebuilt without the wrappers its calendar skin is scoped to.
|
| 1. Every var(--x) in resources/js is defined in a stylesheet or set from React, or belongs to a
|    library that sets it at runtime.
| 2. Every class the canvas skins style is printed by the frontend or the server.
|
*/

const CSS_REACH_RUNTIME_VARIABLES = '/^--(tw|radix|sjs|sjs2|sd|fc|spacing)(-|$)/';

const CSS_REACH_THIRD_PARTY_CLASSES = '/^(fc|sd|sv|sjs)(-|_|$)/';

/** Classes the frontend or the server build at runtime, so no source file spells them out. */
// Variables read but defined nowhere, recorded 2026-12-20 (from-play staging). Their declarations do nothing today;
// defining them would change the look, so they wait for a design pass. Remove an entry once it is fixed.
const CSS_REACH_KNOWN_UNDEFINED = [
    'resources/js/spa/pages/admin/leads/leads.css: --admin-primary',
    'resources/js/spa/styles/physio.css: --color-black',
    'resources/js/spa/styles/physio.css: --color-white',
];

const CSS_REACH_BUILT_CLASSES = [
    '/^appt-fc-event(-type)?--/',
    '/^appt-legend-dot--/',
    '/^appt-loc-fc-event--/',
    '/^pcd-pain-map-marker--/',
    '/^pcd-pain-map-(thumb|editor)__(canvas|image|markers)$/',
];

/**
 * @return array<string, string> path relative to the repo root => contents
 */
function cssReachSources(string $directory, string $extensions): array
{
    $root = dirname(__DIR__, 3);
    $sources = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = substr($file->getPathname(), strlen($root) + 1);

        if (! preg_match($extensions, $relative) || preg_match('#\.test\.|/generated/|/__snapshots__/|/_dev/#', $relative)) {
            continue;
        }

        $sources[$relative] = (string) file_get_contents($file->getPathname());
    }

    ksort($sources);

    return $sources;
}

/**
 * @param  array<string, string>  $sources
 * @return list<string>
 */
function cssReachDefinedVariables(array $sources): array
{
    $defined = [];

    foreach ($sources as $source) {
        foreach (['/(?<![\w-])(--[a-zA-Z][\w-]*)\s*:/', '/[\'"](--[\w-]+)[\'"]\s*[:\]]/', '/setProperty\(\s*[\'"`](--[\w-]+)/', '/\[(--[\w-]+):/'] as $pattern) {
            preg_match_all($pattern, $source, $matches);
            array_push($defined, ...$matches[1]);
        }
    }

    return array_values(array_unique($defined));
}

test('every css variable read with var() has a definition', function (): void {
    $sources = cssReachSources('resources/js', '/\.(tsx?|css|html)$/');
    $defined = array_flip(cssReachDefinedVariables($sources));
    $missing = [];

    foreach ($sources as $path => $source) {
        preg_match_all('/var\(\s*(--[\w-]+)/', $source, $matches);

        foreach (array_unique($matches[1]) as $variable) {
            // `var(--chart-heat-${n})`: a name built in a template literal.
            if (str_ends_with($variable, '-') || isset($defined[$variable]) || preg_match(CSS_REACH_RUNTIME_VARIABLES, $variable)) {
                continue;
            }

            if (! in_array("{$path}: {$variable}", CSS_REACH_KNOWN_UNDEFINED, true)) {
                $missing[] = "{$path}: {$variable}";
            }
        }
    }

    expect($missing)->toBe([], "These variables are defined nowhere, so their declarations do nothing:\n".implode("\n", $missing));
});

test('the canvas skins only style classes something renders', function (): void {
    $printed = implode("\n", [...cssReachSources('resources/js', '/\.(tsx?|html)$/'), ...cssReachSources('app', '/\.php$/')]);
    preg_match_all('/[A-Za-z_][\w-]*/', $printed, $words);
    $words = array_flip($words[0]);
    $dead = [];

    foreach (cssReachSources('resources/js/spa/components/common/canvas', '/\.css$/') as $path => $source) {
        $withoutValues = preg_replace(['#/\*.*?\*/#s', '/\{[^{}]*\}/'], ['', '{}'], $source);
        preg_match_all('/\.([A-Za-z_][\w-]*)(?=[^{}]*\{)/', (string) $withoutValues, $classes);

        foreach (array_unique($classes[1]) as $class) {
            $built = array_filter(CSS_REACH_BUILT_CLASSES, fn (string $pattern): bool => preg_match($pattern, $class) === 1);

            if (! isset($words[$class]) && $built === [] && ! preg_match(CSS_REACH_THIRD_PARTY_CLASSES, $class)) {
                $dead[] = "{$path}: .{$class}";
            }
        }
    }

    expect($dead)->toBe([], "Nothing renders these classes, so their rules never match:\n".implode("\n", $dead));
});
