<?php

declare(strict_types=1);

use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Templates\Support\TemplateFillLayoutResolver;

it('maps the ROM & Strength system template to its custom fill layout', function (): void {
    $template = new Template(['name' => PhysicalExamSystemTemplates::ROM_STRENGTH_NAME]);

    expect(app(TemplateFillLayoutResolver::class)->resolve($template))
        ->toBe('filament.physio.templates.partials.rom-strength-fill-layout');
});

it('returns null for templates without a custom fill layout', function (): void {
    $template = new Template(['name' => 'Custom intake form']);

    expect(app(TemplateFillLayoutResolver::class)->resolve($template))->toBeNull();
});

it('returns null when the template is missing', function (): void {
    expect(app(TemplateFillLayoutResolver::class)->resolve(null))->toBeNull();
});
