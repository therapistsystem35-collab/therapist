<?php

namespace App\Filament\Physio\Templates;

use Filament\Pages\Page;

class TemplateDetails extends Page
{
    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.template-details';
}

