<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;

class Analysis extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'analysis';

    protected string $view = 'filament.physio.pages.analysis';

    public function getTitle(): string
    {
        return 'Analytics';
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
