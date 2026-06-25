<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Filament\Shared\Pages\BaseNotificationsPage;
use BackedEnum;
use UnitEnum;

class Notifications extends BaseNotificationsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?int $navigationSort = 90;

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'notifications';
    }
}
