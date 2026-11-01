<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Component kit guard (Stage 0, report mode)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md (section 3.2, Stage 2)
|
| Stage 2b is strict: every component in that table exists, and none of those
| files accepts a className or style prop.
|
| The rest of Stage 2 stays in report mode until 2a lands. Report mode records
| components that are still missing, and files that still accept a className
| or style prop. It fails when a new component goes missing or a new file
| accepts one of those props.
|
*/

const COMPONENT_KIT_REPORT_MODE = true;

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
        'UploadZone',
        'PricingCard',
        'SegmentedControl',
        'Drawer',
        'SettingsSection',
        'MediaCard',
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
        'FlagSearchableSelect',
        'Checkbox',
        'Switch',
        'RadioGroup',
        'DatePicker',
        'PhoneCountryInput',
        'NationalitySelect',
        'TimezoneSelect',
        'PracticeTimezoneInput',
        'Field',
        'Label',
        'FormFieldError',
        'CharLimitHint',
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
        'InfoTip',
        'Popover',
        'Icon',
        'Stack',
        'Grid',
        'Cluster',
        'PageHeader',
        'Page',
        'Toaster',
        'Skeleton',
        'StatCardSkeleton',
        'StatGridSkeleton',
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
        'UploadZone',
        'PricingCard',
        'SegmentedControl',
        'Drawer',
        'SettingsSection',
        'MediaCard',
    ];
}

/**
 * Stage 2 names that may still be missing. Empty once the kit exports every name.
 *
 * @return list<string>
 */
function componentKitMissingCeiling(): array
{
    return [];
}

/**
 * Files that accept className or style on 2026-11-01.
 *
 * @return list<string>
 */
function componentKitEscapeCeiling(): array
{
    return [
        'resources/js/spa/components/form/DatePicker.tsx',
        'resources/js/spa/components/form/FormFieldError.tsx',
        'resources/js/spa/components/form/Label.tsx',
        'resources/js/spa/components/laralcn/Avatar.tsx',
        'resources/js/spa/components/laralcn/Button.tsx',
        'resources/js/spa/components/laralcn/Collapsible.tsx',
        'resources/js/spa/components/laralcn/DropdownMenu.tsx',
        'resources/js/spa/components/laralcn/Separator.tsx',
        'resources/js/spa/components/laralcn/Sidebar.tsx',
        'resources/js/spa/components/laralcn/Skeleton.tsx',
        'resources/js/spa/components/loading/BrandMark.tsx',
        'resources/js/spa/components/loading/HeartbeatLoader.tsx',
        'resources/js/spa/components/loading/LogoLoader.tsx',
        'resources/js/spa/components/loading/SectionOverlay.tsx',
        'resources/js/spa/components/loading/StatCardSkeleton.tsx',
        'resources/js/spa/components/loading/StatGridSkeleton.tsx',
        'resources/js/spa/components/loading/UploadProgress.tsx',
        'resources/js/spa/components/modal/DraftRestoredNote.tsx',
        'resources/js/spa/components/survey/SurveyForm.tsx',
        'resources/js/spa/components/ui/AnimatedCover.tsx',
        'resources/js/spa/components/ui/Breadcrumb.tsx',
        'resources/js/spa/components/ui/CharLimitHint.tsx',
        'resources/js/spa/components/ui/PageFrame.tsx',
        'resources/js/spa/components/ui/PaginationFooter.tsx',
        'resources/js/spa/components/ui/Popover.tsx',
    ];
}

/**
 * @return list<string> absolute paths
 */
function componentKitSourceFiles(): array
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

        $extension = $file->getExtension();
        if ($extension !== 'tsx' && $extension !== 'ts') {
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
 * @return list<string> paths relative to the project root
 */
function componentKitEscapeHatches(): array
{
    $root = dirname(__DIR__, 3).'/';
    $typeField = '/\b(?:className|style)\s*\??\s*:/';
    $destructure = '/function\s+\w+\s*\(\s*\{[^}]*\b(?:className|style)\b/s';
    $files = [];

    foreach (componentKitSourceFiles() as $file) {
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

test('the component kit does not lose a stage 2 component or grow a className prop', function (): void {
    $missing = componentKitMissingNames();
    $escapes = componentKitEscapeHatches();

    if (! COMPONENT_KIT_REPORT_MODE) {
        expect($missing)->toBe([])
            ->and($escapes)->toBe([]);

        return;
    }

    $newMissing = array_values(array_diff($missing, componentKitMissingCeiling()));
    $newEscapes = array_values(array_diff($escapes, componentKitEscapeCeiling()));

    expect($newMissing)->toBe([])
        ->and($newEscapes)->toBe([]);
});
