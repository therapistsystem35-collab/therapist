<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA icon guard (shadcn migration, Phase 2)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (2.4, 2.6), deleted when done (git history)
|
| - Lucide is the one icon set. @heroicons/react is gone from the SPA and package.json.
|   (UiLayerImportGuardTest keeps lucide-react imports inside components/common/icons.)
| - components/common/icons/index.ts re-exports icons by name, never `export *`.
| - Every `heroicon-o-*` nav name the backend sends (SpaShellBuilder) has a key in
|   registry.ts, so no nav item falls back to the CircleHelp icon.
| - No hand-drawn <svg> in .tsx: icons come from components/common/icons.
|   HeartbeatLoader is the one exception (a brand animation, not an icon).
|   Custom glyphs go in components/common/icons/custom/.
| - The old path-based Icon / iconPaths / RawSvg helpers stay deleted.
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const SPA_ICON_PARITY_EXEMPT_FILES = [
    // patient parity
    'resources/js/spa/pages/patient/components/CaseIcons.tsx',
    'resources/js/spa/pages/patient/components/HomeIcons.tsx',
    'resources/js/spa/shells/patient/icons.tsx',
    // baseline 2026-12-20 (from-play staging): the frozen Admin Leads icons and the progress legend marks
    'resources/js/spa/pages/admin/leads/icons.tsx',
    'resources/js/spa/pages/physio/patients/case/progress/ProgressLegend.tsx',
];

/**
 * @return list<string> paths relative to the project root
 */
function spaIconSourceFiles(): array
{
    $root = dirname(__DIR__, 3).'/';
    $directory = $root.'resources/js/spa';
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        $files[] = str_replace($root, '', str_replace('\\', '/', $file->getPathname()));
    }

    sort($files);

    return $files;
}

/**
 * @return list<string> the keys of OUTLINE_ICONS in registry.ts
 */
function spaIconRegistryKeys(): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/icons/registry.ts');
    if (preg_match('/export const OUTLINE_ICONS = \{(.*?)\}\s*as const/s', $source, $block) !== 1) {
        return [];
    }

    preg_match_all('/^\s*(?:\'([a-z0-9-]+)\'|([a-z0-9]+))\s*:/m', $block[1], $matches, PREG_SET_ORDER);

    return array_values(array_map(static fn (array $match): string => $match[1] !== '' ? $match[1] : $match[2], $matches));
}

test('nothing in the SPA imports @heroicons/react and package.json no longer lists it', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = [];

    foreach (spaIconSourceFiles() as $relative) {
        if (preg_match('/[\'"]@heroicons\/react/', (string) file_get_contents($root.$relative)) === 1) {
            $offenders[] = $relative;
        }
    }

    $package = json_decode((string) file_get_contents($root.'package.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($offenders)->toBe([])
        ->and($package['dependencies'] ?? [])->not->toHaveKey('@heroicons/react')
        ->and($package['devDependencies'] ?? [])->not->toHaveKey('@heroicons/react');
});

test('the icon barrel re-exports Lucide icons by name', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/icons/index.ts');

    expect(preg_match('/^\s*export\s*\*/m', $source))->toBe(0)
        ->and(preg_match('/export\s*\{[^}]+\}\s*from\s*[\'"]lucide-react[\'"]/', $source))->toBe(1);
});

test('every shell nav icon name resolves in the icon registry', function (): void {
    $builder = (string) file_get_contents(dirname(__DIR__, 3).'/app/Core/Spa/SpaShellBuilder.php');
    preg_match_all('/[\'"]heroicon-o-([a-z0-9-]+)[\'"]/', $builder, $matches);
    $navNames = array_values(array_unique($matches[1]));
    sort($navNames);

    expect($navNames)->not->toBe([])
        ->and(array_values(array_diff($navNames, spaIconRegistryKeys())))->toBe([]);
});

test('no hand-drawn svg icons in SPA components', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $allowed = ['resources/js/spa/components/common/loading/HeartbeatLoader.tsx'];
    $offenders = [];

    foreach (spaIconSourceFiles() as $relative) {
        if (in_array($relative, $allowed, true) || in_array($relative, SPA_ICON_PARITY_EXEMPT_FILES, true) || str_starts_with($relative, 'resources/js/spa/components/common/icons/custom/')) {
            continue;
        }

        if (preg_match('/<svg\b/', (string) file_get_contents($root.$relative)) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([]);
});

test('the old path-based icon helpers stay deleted', function (): void {
    $root = dirname(__DIR__, 3).'/';
    $offenders = [];

    foreach (spaIconSourceFiles() as $relative) {
        if (preg_match('/from\s+[\'"][^\'"]*\/(?:ui\/Icon|iconPaths|RawSvg|PhysioIcon|SidebarTabIcon)[\'"]/', (string) file_get_contents($root.$relative)) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([])
        ->and(file_exists($root.'resources/js/spa/components/ui/Icon.tsx'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/components/ui/iconPaths.ts'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/shells/shared/RawSvg.tsx'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/components/common/icons/PhysioIcon.tsx'))->toBeFalse()
        ->and(file_exists($root.'resources/js/spa/shells/shared/SidebarTabIcon.tsx'))->toBeFalse();
});
