<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('does not ship forbidden ApexCharts or GSAP vendor trees under public/js', function (): void {
    expect(public_path('js/app/components/apexcharts.js'))->not->toBeFile()
        ->and(public_path('js/vendor/gsap'))->not->toBeDirectory()
        ->and(public_path('js/filament/public/home-reveal.js'))->not->toBeFile();
});

it('does not ship self-hosted vendor bundles the SPA imports from npm', function (): void {
    expect(public_path('js/vendor'))->not->toBeDirectory()
        ->and(public_path('js/awcodes'))->not->toBeDirectory();
});

it('keeps only the public-site scripts under public/js/filament', function (): void {
    $files = collect(File::allFiles(public_path('js/filament')))
        ->map(fn (SplFileInfo $file): string => str_replace('\\', '/', $file->getRelativePathname()))
        ->sort()
        ->values()
        ->all();

    expect($files)->toBe([
        'public/about-connection-map.js',
        'public/contact.js',
        'public/public-nav.js',
        'web-vitals-rum.js',
    ]);
});
