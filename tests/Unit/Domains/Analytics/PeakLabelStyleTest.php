<?php

declare(strict_types=1);

it('styles the peak label without flip or rotation transforms', function (): void {
    $css = file_get_contents(public_path('css/filament/Physio/Pages/analytics.css'));

    expect($css)->toBeString()
        ->and($css)->toContain('.analytics-peak-label')
        ->and($css)->toContain('transform: none !important')
        ->and($css)->not->toMatch('/\.analytics-peak-label\s*\{[^}]*scaleY\s*\(\s*-1/s')
        ->and($css)->not->toMatch('/\.analytics-peak-label\s*\{[^}]*scaleX\s*\(\s*-1/s')
        ->and($css)->not->toMatch('/\.analytics-peak-label\s*\{[^}]*rotate\s*\(\s*180/s');
});

it('renders peak as an HTML overlay element instead of canvas-only fillText', function (): void {
    $blade = file_get_contents(resource_path('views/filament/physio/pages/analysis.blade.php'));

    expect($blade)->toBeString()
        ->and($blade)->toContain('id="analytics-peak-label"')
        ->and($blade)->toContain('class="analytics-peak-label"')
        ->and($blade)->toContain('positionPeakLabel')
        ->and($blade)->not->toContain("ctx.fillText('Peak'");
});
