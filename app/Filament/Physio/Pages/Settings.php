<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.physio.pages.settings';

    public function getTitle(): string
    {
        return 'Settings';
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
