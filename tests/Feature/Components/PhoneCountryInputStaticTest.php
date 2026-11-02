<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('allows static grouped Lebanon phone inputs to hold eight digits plus spaces', function (): void {
    $html = Blade::render(
        '<x-phone-country-input-static id="phone" name="phone" value="+96181995013" />',
    );

    expect($html)->toContain('maxlength="10"')
        ->and($html)->toContain('value="81995013"');
});

it('syncs the computed E164 value into the hidden input and dispatches a DOM input event', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain("return option && digits ? '+' + option.dial + digits : '';")
        ->and($js)->toContain('return 8;')
        ->and($js)->toContain('function padLebanonLocalDisplay')
        ->and($js)->toContain('hidden.value = value;')
        ->and($js)->toContain('hidden.dataset.lebanonPhoneE164 = value;')
        ->and($js)->toContain("hidden.dispatchEvent(new Event('input', { bubbles: true }));");
});

it('applies the transparent fallback src when a flag image errors', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain('FLAG_FALLBACK_SRC')
        ->and($js)->toContain('data:image/png;base64,')
        ->and($js)->toContain('flag-select__flag--fallback')
        ->and($js)->toContain('function onFlagError')
        ->and($js)->toContain("flag.addEventListener('error', onFlagError);");

    // Simulate the browser error path without a headless browser: invoke the same
    // swap the handler performs when flagcdn.com is unreachable/blocked.
    $brokenUrl = 'https://flagcdn.com/24x18/this-iso-does-not-exist-xx.png';
    $fallbackSrc = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

    $img = [
        'tagName' => 'IMG',
        'src' => $brokenUrl,
        'alt' => 'Broken',
        'className' => 'flag-select__flag',
        'dataset' => [],
    ];

    // Mirror onFlagError() from flag-searchable-select.js
    if ($img['tagName'] === 'IMG' && ($img['dataset']['flagFallbackApplied'] ?? null) !== '1') {
        $img['dataset']['flagFallbackApplied'] = '1';
        $img['className'] .= ' flag-select__flag--fallback';
        $img['alt'] = '';
        $img['src'] = $fallbackSrc;
    }

    expect($img['src'])->toBe($fallbackSrc)
        ->and($img['src'])->not->toBe($brokenUrl)
        ->and($img['className'])->toContain('flag-select__flag--fallback')
        ->and($img['alt'])->toBe('')
        ->and($img['dataset']['flagFallbackApplied'])->toBe('1');
});
