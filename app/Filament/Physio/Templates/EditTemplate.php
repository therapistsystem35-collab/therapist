<?php

namespace App\Filament\Physio\Templates;

use Filament\Pages\Page;

class EditTemplate extends Page
{
    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/create';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.edit-template';
}

