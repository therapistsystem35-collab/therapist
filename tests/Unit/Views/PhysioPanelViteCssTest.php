<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('loads a purged panel Tailwind entry for the SPA shells (no Flux app.css)', function (): void {
    $physio = File::get(resource_path('js/spa/styles/physio.css'));
    $admin = File::get(resource_path('js/spa/styles/admin.css'));
    $patient = File::get(resource_path('js/spa/styles/patient.css'));
    $vite = File::get(base_path('vite.config.js'));
    $panelCss = File::get(resource_path('css/filament-panel.css'));

    foreach ([$physio, $admin, $patient] as $styles) {
        expect($styles)->not->toContain('resources/css/app.css');
    }

    expect($vite)
        ->toContain("'resources/css/filament-panel.css'")
        ->not->toContain("'resources/css/app.css'")
        ->and($panelCss)
        ->toContain('source(none)')
        ->toContain("@source '../js/spa'")
        ->toContain("@source '../views/components/laralcn'")
        ->not->toContain("@source '../views/filament'")
        ->not->toContain("@source '../views/livewire'")
        ->not->toContain('flux.css')
        ->not->toContain('vendor/livewire/flux')
        ->not->toContain('../views/public')
        ->not->toContain('filament/theme.css');
});

it('keeps tm-* form tokens on the static form-modal stylesheet, not the Vite panel bundle', function (): void {
    $formModal = File::get(public_path('css/filament/form-modal.css'));
    $panelCss = File::get(resource_path('css/filament-panel.css'));

    expect($formModal)->toContain('.tm-btn')
        ->and($panelCss)->not->toContain('.tm-btn');
});

it('does not keep a Flux-era app.css entry in the tree', function (): void {
    expect(File::exists(resource_path('css/app.css')))->toBeFalse();
});
