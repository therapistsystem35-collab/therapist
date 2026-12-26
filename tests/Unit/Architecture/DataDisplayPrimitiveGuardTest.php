<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Data display primitive guard (shadcn migration, Phase 6)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (Phase 6), deleted when done (git history)
|
| Each data-display component in components/common is built on its shadcn
| primitive and does not hand-draw the markup that primitive owns again
| (table cells, page and tab buttons, color-mix tints).
|
*/

/**
 * @return array<string, list<string>> common file => the ui primitives it must import
 */
function dataDisplayPrimitiveMap(): array
{
    return [
        'loading/UploadProgress.tsx' => ['@/components/ui/progress'],
        'Collapsible.tsx' => ['@/components/ui/collapsible'],
        'Breadcrumb.tsx' => ['@/components/ui/breadcrumb'],
        'List.tsx' => ['@/components/ui/item'],
        'Tabs.tsx' => ['@/components/ui/tabs'],
        'Pagination.tsx' => [],
        'FooterPager.tsx' => ['@/components/ui/pagination', '@/components/ui/button'],
        'NumberedPager.tsx' => ['@/components/ui/pagination', '@/components/ui/button'],
        'DataTable.tsx' => ['@/components/ui/table', '@/components/ui/skeleton'],
        'Table.tsx' => ['@/components/ui/table'],
    ];
}

/**
 * @return array<string, string> common file => regex of raw tags it must not draw
 */
function dataDisplayRawTagMap(): array
{
    return [
        'Collapsible.tsx' => '/<button\b/',
        'Breadcrumb.tsx' => '/<(nav|ol|li)\b/',
        'List.tsx' => '/<(ul|li)\b/',
        'Tabs.tsx' => '/<button\b|role="tab/',
        'Pagination.tsx' => '/<(button|nav|ul|li)\b/',
        'FooterPager.tsx' => '/<(button|nav|ul|li)\b/',
        'NumberedPager.tsx' => '/<(button|nav|ul|li)\b/',
        'DataTable.tsx' => '/<(table|thead|tbody|tr|th|td)\b|animate-pulse/',
        'Table.tsx' => '/<(table|thead|tbody|tr|th|td)\b/',
    ];
}

function dataDisplaySource(string $file): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/'.$file);
}

test('data display components are built on their shadcn primitives', function (): void {
    $missing = [];

    foreach (dataDisplayPrimitiveMap() as $file => $primitives) {
        $source = dataDisplaySource($file);

        foreach ($primitives as $primitive) {
            if (! str_contains($source, "from '{$primitive}'")) {
                $missing[] = "{$file}: {$primitive}";
            }
        }
    }

    expect($missing)->toBe([]);
});

test('data display components draw none of the markup their primitive owns', function (): void {
    $raw = [];

    foreach (dataDisplayRawTagMap() as $file => $pattern) {
        if (preg_match($pattern, dataDisplaySource($file), $match) === 1) {
            $raw[] = "{$file}: {$match[0]}";
        }
    }

    expect($raw)->toBe([]);
});

test('the shell header breadcrumb renders the kit Breadcrumb, not its own trail', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/shells/shared/HeaderBreadcrumb.tsx');

    expect($source)->toContain("from '@/components/common/Breadcrumb'")
        ->and(preg_match('/<(nav|ol|li)\b/', $source))->toBe(0);
});

test('data display components use theme tokens, not color-mix tints', function (): void {
    $tinted = [];

    foreach (array_keys(dataDisplayPrimitiveMap()) as $file) {
        if (str_contains(dataDisplaySource($file), '[color-mix(')) {
            $tinted[] = $file;
        }
    }

    expect($tinted)->toBe([]);
});
