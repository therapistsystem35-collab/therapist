<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;

class TemplatesList extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.physio.pages.templates';

    public function getTitle(): string
    {
        return 'Templates';
    }

    public function getSubheading(): ?string
    {
        return 'Build reusable patient intake and assessment forms.';
    }
}

