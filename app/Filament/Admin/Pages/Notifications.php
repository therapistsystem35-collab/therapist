<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Notifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.notifications';

    protected static ?string $title = 'Notifications';

    protected ?string $subheading = 'System messages and alerts for administrators.';

    protected static ?int $navigationSort = 32;
}
