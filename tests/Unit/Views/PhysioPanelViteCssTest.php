<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('loads thin portal Tailwind entries for the SPA shells (no Filament panel CSS)', function (): void {
    $physio = File::get(resource_path('js/spa/styles/physio.css'));
    $admin = File::get(resource_path('js/spa/styles/admin.css'));
    $patient = File::get(resource_path('js/spa/styles/patient.css'));
    $app = File::get(resource_path('js/spa/styles/app.css'));
    $vite = File::get(base_path('vite.config.js'));

    foreach ([$physio, $admin, $patient] as $styles) {
        expect($styles)
            ->toContain("@import './app.css';")
            ->not->toContain('resources/css/app.css')
            ->not->toContain('public/css/filament')
            ->not->toContain('layer(legacy)');
    }

    expect($app)
        ->toContain("@import 'tailwindcss';")
        ->toContain("@import './tokens.css';")
        ->not->toContain('@layer legacy');

    expect($vite)
        ->toContain("'resources/js/spa/styles/physio.css'")
        ->toContain("'resources/js/spa/styles/admin.css'")
        ->toContain("'resources/js/spa/styles/patient.css'")
        ->not->toContain("'resources/css/filament-panel.css'")
        ->not->toContain("'resources/css/app.css'")
        ->not->toContain('styles/base/');

    expect(File::exists(resource_path('css/filament-panel.css')))->toBeFalse();
    expect(File::exists(public_path('css/filament')))->toBeFalse();
});

it('keeps kit toast/modal chrome in the SPA kit (sonner, Radix), not a Filament form-modal sheet', function (): void {
    $tokens = File::get(resource_path('js/spa/styles/tokens.css'));
    $toaster = File::get(resource_path('js/spa/components/common/Toaster.tsx'));

    expect(File::exists(public_path('css/filament/form-modal.css')))->toBeFalse()
        ->and($toaster)->toContain("from '@/components/ui/sonner'")
        ->and($tokens)->not->toContain('.tl-toast')
        ->and($tokens)->not->toContain('.tm-btn');
});

it('does not keep a Flux-era app.css entry in the tree', function (): void {
    expect(File::exists(resource_path('css/app.css')))->toBeFalse();
});
