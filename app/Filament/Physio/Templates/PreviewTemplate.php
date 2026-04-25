<?php

namespace App\Filament\Physio\Templates;

use Filament\Pages\Page;

class PreviewTemplate extends Page
{
    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/preview';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.preview-template';
}

