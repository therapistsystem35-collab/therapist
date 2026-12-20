<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Component kit guard
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md (section 3.2, Stage 2), retired in 56bc5111 (see git history).
|
| Strict since Stage 11: every Stage 2 component exists, and no file under
| components/common/ (the app kit) accepts a className or style prop.
| components/ui/ holds the shadcn primitives, which take className by design;
| only components/common passes it (UiLayerImportGuardTest keeps pages out).
|
*/

/**
 * Stage 2b. These exist, and the file that exports each one accepts no
 * className or style prop.
 *
 * @return list<string>
 */
function componentKitStage2bNames(): array
{
    return [
        'StatCard',
        'StatGrid',
        'DataTable',
        'Toolbar',
        'SearchInput',
        'FilterSelect',
        'FilterChips',
        'PeriodPicker',
        'DescriptionList',
        'DetailHeader',
        'ChartCard',
        'Timeline',
        'ListRow',
        'List',
        'FileList',
        'PricingCard',
        'SegmentedControl',
        'Drawer',
        'SettingsSection',
        'MediaCard',
        // UI standardization, Phase 4.
        'FilterBar',
        'DateRangeFilter',
        'RowActions',
        'IdentityCell',
        'SummaryStrip',
        'EntityHeader',
        'FormSection',
        'StickySaveBar',
        'PasswordInput',
        'FileField',
        'TimeField',
        'ChoiceGroup',
        'QueryBoundary',
        'PageSkeleton',
    ];
}

/**
 * Stage 2a and 2b. A name is present when components/ exports it.
 *
 * @return list<string>
 */
function componentKitRequiredNames(): array
{
    return [
        'Button',
        'Input',
        'Textarea',
        'Select',
        'SearchableSelect',
        'Combobox',
        'FlagSearchableSelect',
        'Checkbox',
        'Switch',
        'RadioGroup',
        'DatePicker',
        'PhoneCountryInput',
        'NationalitySelect',
        'Field',
        'Label',
        'FormFieldError',
        'FormModal',
        'ConfirmModal',
        'Card',
        'Table',
        'Tabs',
        'Badge',
        'Alert',
        'EmptyState',
        'Pagination',
        'Breadcrumb',
        'Tooltip',
        'Popover',
        'Icon',
        'UiIcon',
        'Stack',
        'Grid',
        'Cluster',
        'PageHeader',
        'Page',
        'Toaster',
        'Skeleton',
        'TableOverlay',
        'SectionOverlay',
        'UploadProgress',
        'HeartbeatLoader',
        'Avatar',
        'DropdownMenu',
        'Separator',
        'Collapsible',
        'StatCard',
        'StatGrid',
        'DataTable',
        'Toolbar',
        'SearchInput',
        'FilterSelect',
        'FilterChips',
        'PeriodPicker',
        'DescriptionList',
        'DetailHeader',
        'ChartCard',
        'Timeline',
        'ListRow',
        'List',
        'FileList',
        'PricingCard',
        'SegmentedControl',
        'Drawer',
        'SettingsSection',
        'MediaCard',
        // React-only frontend plan S3.2: the site's plan comparison.
        'ComparisonTable',
        // UI standardization, Phase 4.
        'FilterBar',
        'DateRangeFilter',
        'RowActions',
        'IdentityCell',
        'SummaryStrip',
        'EntityHeader',
        'FormSection',
        'StickySaveBar',
        'PasswordInput',
        'FileField',
        'TimeField',
        'ChoiceGroup',
        'QueryBoundary',
        'PageSkeleton',
    ];
}

/**
 * @return list<string> absolute paths
 */
function componentKitSourceFiles(): array
{
    $directory = dirname(__DIR__, 3).'/resources/js/spa/components/common';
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

        $extension = $file->getExtension();
        if ($extension !== 'tsx' && $extension !== 'ts') {
            continue;
        }

        // Tests are not components: their fixtures (FullCalendar events, mocks) may carry a className key.
        if (preg_match('/\.test\.tsx?$/', $file->getFilename()) === 1) {
            continue;
        }

        $files[] = $file->getPathname();
    }

    sort($files);

    return $files;
}

/**
 * @return list<string>
 */
function componentKitMissingNames(): array
{
    $found = [];

    foreach (componentKitSourceFiles() as $file) {
        $source = (string) file_get_contents($file);

        foreach (componentKitRequiredNames() as $name) {
            $quoted = preg_quote($name, '/');
            $exported = preg_match('/export\s+(?:function|const|class)\s+'.$quoted.'\b/', $source) === 1
                || preg_match('/export\s*\{[^}]*\b'.$quoted.'\b/', $source) === 1;

            if ($exported) {
                $found[$name] = true;
            }
        }
    }

    $missing = [];
    foreach (componentKitRequiredNames() as $name) {
        if (! isset($found[$name])) {
            $missing[] = $name;
        }
    }

    sort($missing);

    return $missing;
}

/**
 * A file accepts the prop when a type field declares it, or a function
 * parameter destructures it. JSX className="…" does not count.
 *
 * @param  list<string>|null  $sourceFiles  absolute paths (default: components/common)
 * @return list<string> paths relative to the project root
 */
function componentKitEscapeHatches(?array $sourceFiles = null): array
{
    $root = dirname(__DIR__, 3).'/';
    $typeField = '/\b(?:className|style)\s*\??\s*:/';
    $destructure = '/function\s+\w+\s*\(\s*\{[^}]*\b(?:className|style)\b/s';
    $files = [];

    foreach ($sourceFiles ?? componentKitSourceFiles() as $file) {
        $source = (string) file_get_contents($file);
        if (preg_match($typeField, $source) !== 1 && preg_match($destructure, $source) !== 1) {
            continue;
        }

        $files[] = str_replace($root, '', $file);
    }

    sort($files);

    return $files;
}

test('stage 2b components exist and accept no className or style prop', function (): void {
    $missing = array_values(array_intersect(componentKitMissingNames(), componentKitStage2bNames()));
    $root = dirname(__DIR__, 3).'/';
    $escapes = [];

    foreach (componentKitEscapeHatches() as $relative) {
        $source = (string) file_get_contents($root.$relative);

        foreach (componentKitStage2bNames() as $name) {
            $quoted = preg_quote($name, '/');
            $exported = preg_match('/export\s+(?:function|const|class)\s+'.$quoted.'\b/', $source) === 1
                || preg_match('/export\s*\{[^}]*\b'.$quoted.'\b/', $source) === 1;

            if ($exported) {
                $escapes[] = $relative;
                break;
            }
        }
    }

    sort($missing);
    sort($escapes);

    expect($missing)->toBe([])
        ->and($escapes)->toBe([]);
});

test('every stage 2 component exists and no component accepts a className or style prop', function (): void {
    expect(componentKitMissingNames())->toBe([])
        ->and(componentKitEscapeHatches())->toBe([]);
});

/*
| shadcn migration, Phase 3: controls use shadcn's 36px height (h-9, size-9).
| The old 40px control scale (--spacing-control, h-control, size-control) and
| the shared controlClass string are gone; controls build on components/ui.
*/
test('the old control height and the shared control class do not come back', function (): void {
    $spa = dirname(__DIR__, 3).'/resources/js/spa/';
    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($spa, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! in_array($file->getExtension(), ['ts', 'tsx', 'css'], true)) {
            continue;
        }

        $relative = str_replace($spa, '', str_replace('\\', '/', $file->getPathname()));
        $source = (string) file_get_contents($file->getPathname());

        if (preg_match_all('/(?<![\w-])(?:h-control|size-control|--spacing-control|controlClass)(?![\w-])/', $source, $matches) > 0) {
            foreach (array_unique($matches[0]) as $token) {
                $hits[] = "{$relative}: {$token}";
            }
        }
    }

    sort($hits);

    expect(is_file($spa.'components/common/control.ts'))->toBeFalse()
        ->and($hits)->toBe([]);
});

/*
| React-only frontend plan S3.3: the site kit (site/components), the mail templates
| and the print templates build on the app kit and take no className or style prop
| either. Strict from the start.
*/
test('site, mail and print components accept no className or style prop', function (): void {
    $root = dirname(__DIR__, 3).'/resources/js/';
    $files = [];

    foreach (['site/components', 'mail', 'print'] as $area) {
        if (! is_dir($root.$area)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$area, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['ts', 'tsx'], true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    expect(componentKitEscapeHatches($files))->toBe([]);
});
