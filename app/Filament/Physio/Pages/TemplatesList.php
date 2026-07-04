<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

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

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }
}

