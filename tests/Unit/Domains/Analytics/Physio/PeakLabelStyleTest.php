<?php

declare(strict_types=1);

it('highlights the peak bar via Chart.js colors instead of a flipped DOM label', function (): void {
    $charts = (string) file_get_contents(base_path('resources/js/spa/pages/physio/analysisCharts.ts'));
    $page = (string) file_get_contents(base_path('resources/js/spa/pages/physio/AnalysisPage.tsx'));

    expect($charts)
        ->toContain('export function peakChart')
        ->toContain('palette.volume')
        ->toContain('palette.volumeMuted')
        ->not->toContain("fillText('Peak'")
        ->and($page)->toContain('Peak appointment hours')
        ->and($page)->not->toContain('analytics-peak-label')
        ->and(file_exists(public_path('css/filament/Physio/Pages/analytics.css')))->toBeFalse();
});
