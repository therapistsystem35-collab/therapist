<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

it('does not ship forbidden ApexCharts or GSAP vendor trees under public/js', function (): void {
    expect(public_path('js/app/components/apexcharts.js'))->not->toBeFile()
        ->and(public_path('js/vendor/gsap'))->not->toBeDirectory()
        ->and(public_path('js/filament/public/home-reveal.js'))->not->toBeFile();
});

it('keeps Chart.js vendor tree for panel charts', function (): void {
    expect(public_path('js/vendor/chart.js'))->toBeDirectory();
});
