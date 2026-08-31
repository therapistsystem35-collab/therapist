<?php

declare(strict_types=1);

namespace App\Domains\Templates\Support;

use App\Domains\Templates\Models\Template;

final class TemplateFillLayoutResolver
{
    /**
     * Blade view for a template-specific fill layout, or null for the generic field loop.
     */
    public function resolve(?Template $template): ?string
    {
        if ($template === null) {
            return null;
        }

        return match ($template->name) {
            PhysicalExamSystemTemplates::ROM_STRENGTH_NAME => 'filament.physio.templates.partials.rom-strength-fill-layout',
            default => null,
        };
    }
}
