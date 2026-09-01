<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('loads a purged panel Tailwind entry instead of marketing app.css', function (): void {
    $styles = File::get(resource_path('views/filament/physio/styles.blade.php'));
    $vite = File::get(base_path('vite.config.js'));
    $panelCss = File::get(resource_path('css/filament-panel.css'));

    expect($styles)
        ->toContain("resources/css/filament-panel.css")
        ->not->toContain("resources/css/app.css")
        ->and($vite)->toContain("'resources/css/filament-panel.css'")
        ->and($panelCss)
        ->toContain("source(none)")
        ->toContain("@source '../views/filament'")
        ->toContain("@source '../views/components/laralcn'")
        ->not->toContain('flux.css')
        ->not->toContain("vendor/livewire/flux")
        ->not->toContain('../views/public')
        ->not->toContain("theme.css");
});

it('keeps tm-* form tokens on the static form-modal stylesheet, not the Vite panel bundle', function (): void {
    $formModal = File::get(public_path('css/filament/form-modal.css'));
    $panelCss = File::get(resource_path('css/filament-panel.css'));

    expect($formModal)->toContain('.tm-btn')
        ->and($panelCss)->not->toContain('.tm-btn');
});
