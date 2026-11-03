<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Combobox primitive guard (shadcn migration, Phase 7)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (Phase 7), deleted when done (git history)
|
| Every searchable picker (country, dial code, nationality, timezone) goes
| through components/common/Combobox, which is built on shadcn popover +
| command (cmdk). SearchableSelect only supplies renderers and the search
| rule; it draws no panel, button or input of its own and no longer uses the
| hand-made click-outside / Escape hooks.
|
| Combobox filters with the app's own rule (shouldFilter={false}), so cmdk's
| fuzzy ranking never changes what a search returns, and it stops Escape from
| reaching an enclosing modal's window-level Escape handler.
|
*/

function comboboxPrimitiveSource(string $file): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/spa/components/common/'.$file);
}

test('combobox is built on shadcn popover and command', function (): void {
    $source = comboboxPrimitiveSource('Combobox.tsx');

    expect($source)->toContain("from '@/components/ui/popover'")
        ->and($source)->toContain("from '@/components/ui/command'")
        ->and($source)->toContain('shouldFilter={false}')
        ->and($source)->toContain('onEscapeKeyDown')
        ->and($source)->not->toMatch('/<(input|button)\b/');
});

test('searchable select is a thin preset over combobox', function (): void {
    $source = comboboxPrimitiveSource('SearchableSelect.tsx');

    expect($source)->toContain("from './Combobox'")
        ->and($source)->toContain('optionMatchesQuery')
        ->and($source)->not->toContain('@/lib/overlay')
        ->and($source)->not->toMatch('/<(input|button)\b/');
});

test('the picker presets keep going through searchable select', function (): void {
    foreach (['FlagSearchableSelect.tsx', 'TimezoneSelect.tsx'] as $file) {
        expect(comboboxPrimitiveSource($file))->toContain("from './SearchableSelect'");
    }

    foreach (['NationalitySelect.tsx', 'PhoneCountryInput.tsx'] as $file) {
        expect(comboboxPrimitiveSource($file))->toContain("from './FlagSearchableSelect'");
    }

    expect(comboboxPrimitiveSource('PracticeTimezoneInput.tsx'))->toContain("from './TimezoneSelect'");
});
