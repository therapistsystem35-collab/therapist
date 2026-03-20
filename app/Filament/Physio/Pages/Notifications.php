<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Notifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notifications';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.physio.pages.notifications';

    public function getTitle(): string
    {
        return 'Notifications';
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
