<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Panel;
use Filament\Pages\Page;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.physio.pages.dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 1;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }
}
