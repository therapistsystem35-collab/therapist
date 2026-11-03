<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Form control primitive guard (shadcn migration, Phase 4)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (Phase 4), deleted when done (git history)
|
| Each Batch B control in components/common is built on its shadcn primitive
| (Radix gives Space to toggle and arrow keys within groups), and none of
| them draws a raw <input>, <select> or <button> of its own again.
| Checkbox takes onCheckedChange(checked), never onChange(event).
|
*/

/**
 * @return array<string, list<string>> common file => the ui primitives it must import
 */
function formControlPrimitiveMap(): array
{
    return [
        'Checkbox.tsx' => ['@/components/ui/checkbox'],
        'Switch.tsx' => ['@/components/ui/switch'],
        'RadioGroup.tsx' => ['@/components/ui/radio-group'],
        'Select.tsx' => ['@/components/ui/native-select'],
        'FilterSelect.tsx' => ['@/components/ui/native-select', '@/components/ui/toggle-group'],
        'SegmentedControl.tsx' => ['@/components/ui/toggle-group'],
        'SearchInput.tsx' => ['@/components/ui/input-group'],
    ];
}

function formControlPrimitiveSource(string $file): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/'.$file);
}

test('batch B controls are built on their shadcn primitives', function (): void {
    $missing = [];

    foreach (formControlPrimitiveMap() as $file => $primitives) {
        $source = formControlPrimitiveSource($file);

        foreach ($primitives as $primitive) {
            if (! str_contains($source, "from '{$primitive}'")) {
                $missing[] = "{$file}: {$primitive}";
            }
        }
    }

    expect($missing)->toBe([]);
});

test('batch B controls draw no raw input, select or button', function (): void {
    $raw = [];

    foreach (array_keys(formControlPrimitiveMap()) as $file) {
        if (preg_match('/<(input|select|button)\b/', formControlPrimitiveSource($file), $match) === 1) {
            $raw[] = "{$file}: <{$match[1]}>";
        }
    }

    expect($raw)->toBe([]);
});

test('checkbox exposes onCheckedChange, not onChange', function (): void {
    $source = formControlPrimitiveSource('Checkbox.tsx');

    expect($source)->toContain('onCheckedChange?: (checked: boolean) => void')
        ->and($source)->toContain("'onChange'");
});
