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

it('renders peak hours in the chart wrap instead of canvas fillText', function (): void {
    $page = (string) file_get_contents(base_path('resources/js/spa/pages/physio/AnalysisPage.tsx'));
    $charts = (string) file_get_contents(base_path('resources/js/spa/pages/physio/analysisCharts.ts'));

    expect($page)->toContain('analytics-peak-chart-wrap')
        ->and($charts)->not->toContain("fillText('Peak'");
});
