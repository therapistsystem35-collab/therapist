<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| UI layer import guard (shadcn migration, Phase 0.7)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (2.1, 2.6, 2.7), deleted when done (git history)
|
| components/ui      shadcn primitives. Only components/common imports them.
| components/common  the app kit. Pages, shells and lib import only this.
|
| - Nothing outside components/ imports components/ui, radix-ui or lucide-react.
| - radix-ui and cmdk are imported only inside components/ui.
| - lucide-react is imported only inside components/ui and components/common/icons.
| - lucide-react is never imported as a namespace (`import * as`), so icons tree-shake.
|
*/

// Production parity copies, to be removed when the pages move to the kit.
const UI_LAYER_PARITY_EXEMPT_FILES = [
    // physio parity
    'components/common/booking-settings/BookingInfo.tsx',
    'pages/physio/settings/RemindersPreview.tsx',
    // baseline 2026-12-20 (from-play staging): frozen Admin Leads drawer, dashboard skeleton, progress toggle
    'pages/admin/LeadDrawer.tsx',
    'pages/physio/DashboardPage.tsx',
    'pages/physio/patients/case/progress/ProgressSeriesCard.tsx',
];

/**
 * @return list<string> paths relative to resources/js/spa
 */
function uiLayerSourceFiles(): array
{
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    if (! is_dir($spa)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            $files[] = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        }
    }

    sort($files);

    return $files;
}

/**
 * @return list<string> every module specifier the file imports or re-exports
 */
function uiLayerSpecifiers(string $source): array
{
    preg_match_all('/(?:\bfrom|\bimport)\s*\(?\s*[\'"]([^\'"]+)[\'"]/', $source, $matches);

    return $matches[1];
}

function uiLayerIsShadcnImport(string $specifier): bool
{
    return preg_match('#(^@/components/ui(/|$))|(^\.{1,2}/(.*/)?components/ui(/|$))|(^\.{1,2}/(\.\./)*ui/)#', $specifier) === 1;
}

/**
 * @return list<string> "file: specifier" violations
 */
function uiLayerViolations(): array
{
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $violations = [];

    foreach (uiLayerSourceFiles() as $relative) {
        if (in_array($relative, UI_LAYER_PARITY_EXEMPT_FILES, true)) {
            continue;
        }

        $inUi = str_starts_with($relative, 'components/ui/');
        $inCommon = str_starts_with($relative, 'components/common/');
        $inIcons = str_starts_with($relative, 'components/common/icons/');
        $source = (string) file_get_contents($spa.$relative);

        foreach (uiLayerSpecifiers($source) as $specifier) {
            $isRadix = $specifier === 'radix-ui' || str_starts_with($specifier, '@radix-ui/');
            $isLucide = $specifier === 'lucide-react' || str_starts_with($specifier, 'lucide-react/');

            if (! $inUi && ! $inCommon && uiLayerIsShadcnImport($specifier)) {
                $violations[] = "{$relative}: {$specifier} (import from components/common instead)";
            }

            if ($isRadix && ! $inUi) {
                $violations[] = "{$relative}: {$specifier} (only components/ui imports Radix)";
            }

            if ($specifier === 'cmdk' && ! $inUi) {
                $violations[] = "{$relative}: {$specifier} (only components/ui imports cmdk; use components/common/Combobox)";
            }

            if ($isLucide && ! $inUi && ! $inIcons) {
                $violations[] = "{$relative}: {$specifier} (import icons from components/common/icons)";
            }
        }

        if (preg_match('/import\s+\*\s+as\s+\w+\s+from\s+[\'"]lucide-react/', $source) === 1) {
            $violations[] = "{$relative}: import * from lucide-react (use named imports)";
        }
    }

    sort($violations);

    return $violations;
}

test('pages, shells and lib import the app kit, not shadcn primitives, Radix or Lucide', function (): void {
    expect(uiLayerViolations())->toBe([]);
});

test('the shadcn import matcher recognises every way a page can reach components/ui', function (): void {
    expect(uiLayerIsShadcnImport('@/components/ui/button'))->toBeTrue()
        ->and(uiLayerIsShadcnImport('../../components/ui/dialog'))->toBeTrue()
        ->and(uiLayerIsShadcnImport('../ui/button'))->toBeTrue()
        ->and(uiLayerIsShadcnImport('@/components/common/Button'))->toBeFalse()
        ->and(uiLayerIsShadcnImport('../../components/common/icons'))->toBeFalse();
});

test('only the two inline disclosures use the hand-made lib/overlay hooks', function (): void {
    // Overlays (dialogs, menus, popovers, sheets, comboboxes) are Radix through components/common.
    // These two are inline, not overlays: the Notifications filter panel and the FormModal help text.
    // Anything new uses a kit Popover, DropdownMenu, Combobox or CommandPalette.
    $allowed = [
        'components/common/modal/FormModal.tsx',
        'pages/shared/NotificationsPage.tsx',
    ];
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $users = [];

    foreach (uiLayerSourceFiles() as $relative) {
        foreach (uiLayerSpecifiers((string) file_get_contents($spa.$relative)) as $specifier) {
            if (preg_match('#(^@/lib/overlay$)|(^(\.\./)+lib/overlay$)#', $specifier) === 1) {
                $users[] = $relative;
            }
        }
    }

    sort($users);

    expect(array_values(array_diff($users, $allowed)))->toBe([]);
});

/*
| React-only frontend plan S3.3: the site, mail and print templates sit on the app
| kit too. They never reach components/ui, Radix, cmdk, Lucide or the hand-made
| overlay hooks. Strict from the start.
*/
test('site, mail and print import the app kit, not shadcn primitives, Radix, cmdk, Lucide or lib/overlay', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/';
    $violations = [];

    foreach (['site', 'mail', 'print'] as $area) {
        if (! is_dir($root.$area)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$area, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
                continue;
            }

            $relative = str_replace($root, '', str_replace('\\', '/', $file->getPathname()));
            foreach (uiLayerSpecifiers((string) file_get_contents($file->getPathname())) as $specifier) {
                $forbidden = uiLayerIsShadcnImport($specifier)
                    || $specifier === 'radix-ui' || str_starts_with($specifier, '@radix-ui/')
                    || $specifier === 'cmdk'
                    || $specifier === 'lucide-react' || str_starts_with($specifier, 'lucide-react/')
                    || preg_match('#(^@/lib/overlay$)|(^(\.\./)+lib/overlay$)#', $specifier) === 1;

                if ($forbidden) {
                    $violations[] = "{$relative}: {$specifier}";
                }
            }
        }
    }

    sort($violations);

    expect($violations)->toBe([]);
});
